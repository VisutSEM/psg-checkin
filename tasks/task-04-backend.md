# Task 4: Backend development

All paths are inside `backend/`. Complete Task 5 before running a scan.

**database/migrations/2026_12_05_000001_create_attendance_tables.php**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_admin')->default(false));

        Schema::create('branches', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->unsignedInteger('radius_m')->default(100);
            $t->string('telegram_chat_id');
            $t->string('qr_secret', 64);
            $t->string('kiosk_key', 64);
            $t->timestamps();
        });

        Schema::create('branch_user', function (Blueprint $t) {
            $t->foreignId('branch_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->primary(['branch_id', 'user_id']);
        });

        Schema::create('attendances', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('branch_id')->constrained();
            $t->date('work_date');
            $t->dateTime('check_in_at');
            $t->dateTime('check_out_at')->nullable();
            $t->decimal('check_in_lat', 10, 7);
            $t->decimal('check_in_lng', 10, 7);
            $t->decimal('check_out_lat', 10, 7)->nullable();
            $t->decimal('check_out_lng', 10, 7)->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'work_date']);
            $t->index(['branch_id', 'work_date']);
        });

        Schema::create('attendance_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('branch_id')->nullable()->constrained();
            $t->string('result');
            $t->string('reason')->nullable();
            $t->unsignedInteger('distance_m')->nullable();
            $t->timestamps();
        });

        Schema::create('branch_reports', function (Blueprint $t) {
            $t->id();
            $t->foreignId('branch_id')->constrained();
            $t->date('work_date');
            $t->dateTime('sent_at');
            $t->unique(['branch_id', 'work_date']);
        });
    }

    public function down(): void
    {
        foreach (['branch_reports', 'attendance_logs', 'attendances', 'branch_user', 'branches'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_admin'));
    }
};
```

**app/Models/User.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_admin' => 'boolean'];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }
}
```

**app/Models/Branch.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = ['name', 'latitude', 'longitude', 'radius_m', 'telegram_chat_id'];
    protected $hidden = ['qr_secret', 'kiosk_key'];

    protected static function booted(): void
    {
        static::creating(function (Branch $b) {
            $b->qr_secret = bin2hex(random_bytes(32));
            $b->kiosk_key = bin2hex(random_bytes(32));
        });
    }
}
```

**app/Models/Attendance.php**
```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['work_date' => 'date:Y-m-d', 'check_in_at' => 'datetime', 'check_out_at' => 'datetime'];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}
```

**config/attendance.php**
```php
<?php

return [
    'telegram_token' => env('TELEGRAM_BOT_TOKEN'),
    'max_accuracy_m' => (int) env('GPS_MAX_ACCURACY_M', 50),
    'qr_ttl' => 30,
    'max_shift_hours' => 20,
];
```

**app/Support/Geo.php**
```php
<?php

namespace App\Support;

class Geo
{
    /** Haversine distance in metres. */
    public static function distance(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371000 * 2 * asin(min(1, sqrt($a)));
    }
}
```

**app/Support/QrToken.php**
```php
<?php

namespace App\Support;

class QrToken
{
    public static function make(int $branchId, string $secret, int $time, int $ttl): string
    {
        $window = intdiv($time, $ttl);

        return "$branchId.$window." . hash_hmac('sha256', "$branchId.$window", $secret);
    }

    /** Accepts the current and the previous window. */
    public static function valid(string $token, int $branchId, string $secret, int $time, int $ttl): bool
    {
        return hash_equals(self::make($branchId, $secret, $time, $ttl), $token)
            || hash_equals(self::make($branchId, $secret, $time - $ttl, $ttl), $token);
    }
}
```

**app/Services/AttendanceService.php**
```php
<?php

namespace App\Services;

use App\Jobs\SendBranchReport;
use App\Jobs\SendTelegramMessage;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use App\Support\Geo;
use App\Support\QrToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AttendanceService
{
    public function scan(User $user, array $data): array
    {
        $branch = Branch::find((int) strtok($data['qr'], '.'));

        if (! $branch || ! QrToken::valid($data['qr'], $branch->id, $branch->qr_secret, now()->timestamp, config('attendance.qr_ttl'))) {
            $this->reject($user, null, 'QR code invalid or expired');
        }
        if (! $user->branches()->whereKey($branch->id)->exists()) {
            $this->reject($user, $branch, 'You are not assigned to this branch');
        }
        if ($data['accuracy'] > config('attendance.max_accuracy_m')) {
            $this->reject($user, $branch, 'GPS signal too weak, please retry');
        }

        $distance = (int) round(Geo::distance($data['latitude'], $data['longitude'], (float) $branch->latitude, (float) $branch->longitude));
        if ($distance > $branch->radius_m) {
            $this->reject($user, $branch, 'Outside branch', $distance);
        }

        [$action, $attendance] = DB::transaction(function () use ($user, $branch, $data, $distance) {
            // Lock the user row so a double tap cannot create two records.
            User::whereKey($user->id)->lockForUpdate()->first();

            $open = Attendance::where('user_id', $user->id)
                ->whereNull('check_out_at')
                ->where('check_in_at', '>=', now()->subHours(config('attendance.max_shift_hours')))
                ->latest('check_in_at')
                ->first();

            if ($open) {
                if ($open->branch_id !== $branch->id) {
                    $this->fail('Check out at the branch where you checked in');
                }
                if ($open->check_in_at->gt(now()->subMinute())) {
                    $this->fail('You just checked in');
                }
                $open->update([
                    'check_out_at' => now(),
                    'check_out_lat' => $data['latitude'],
                    'check_out_lng' => $data['longitude'],
                ]);
                $result = ['check_out', $open];
            } else {
                if (Attendance::where('user_id', $user->id)->whereDate('work_date', today())->exists()) {
                    $this->fail('Attendance already completed today');
                }
                $result = ['check_in', Attendance::create([
                    'user_id' => $user->id,
                    'branch_id' => $branch->id,
                    'work_date' => today(),
                    'check_in_at' => now(),
                    'check_in_lat' => $data['latitude'],
                    'check_in_lng' => $data['longitude'],
                ])];
            }

            $this->log($user, $branch, $result[0], null, $distance);

            return $result;
        });

        $label = $action === 'check_in' ? '🟢 Check-in' : '🔴 Check-out';
        SendTelegramMessage::dispatch(
            $branch->telegram_chat_id,
            "$label\n{$user->name}\n{$branch->name}\n" . now()->format('d/m/Y H:i') . "\n{$distance} m"
        );

        if ($action === 'check_out' && ! Attendance::where('branch_id', $branch->id)
            ->whereDate('work_date', $attendance->work_date)
            ->whereNull('check_out_at')
            ->exists()) {
            SendBranchReport::dispatch($branch->id, $attendance->work_date->toDateString());
        }

        return ['action' => $action, 'branch' => $branch->name, 'time' => now()->toIso8601String()];
    }

    private function reject(User $user, ?Branch $branch, string $reason, ?int $distance = null): never
    {
        $this->log($user, $branch, 'rejected', $reason, $distance);
        $this->fail($reason);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['scan' => $message]);
    }

    private function log(User $user, ?Branch $branch, string $result, ?string $reason, ?int $distance): void
    {
        DB::table('attendance_logs')->insert([
            'user_id' => $user->id,
            'branch_id' => $branch?->id,
            'result' => $result,
            'reason' => $reason,
            'distance_m' => $distance,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
```

**app/Http/Controllers/AuthController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Wrong email or password']);
        }

        return ['token' => $user->createToken('pwa', ['*'], now()->addDays(30))->plainTextToken];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }
}
```

**app/Http/Controllers/AttendanceController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Services\AttendanceService;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function me(Request $request)
    {
        return [
            'name' => $request->user()->name,
            'today' => Attendance::where('user_id', $request->user()->id)->whereDate('work_date', today())->first(),
        ];
    }

    public function scan(Request $request, AttendanceService $service)
    {
        return $service->scan($request->user(), $request->validate([
            'qr' => 'required|string|max:200',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy' => 'required|numeric|min:0',
        ]));
    }
}
```

**app/Http/Controllers/KioskController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Support\QrToken;
use Illuminate\Http\Request;

class KioskController extends Controller
{
    public function qr(Request $request, Branch $branch)
    {
        abort_unless(hash_equals($branch->kiosk_key, (string) $request->header('X-Kiosk-Key')), 403);

        return [
            'branch' => $branch->name,
            'qr' => QrToken::make($branch->id, $branch->qr_secret, now()->timestamp, config('attendance.qr_ttl')),
        ];
    }
}
```

**app/Http/Controllers/AdminController.php**
```php
<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;

class AdminController extends Controller
{
    private function branchRules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_m' => 'required|integer|between:20,1000',
            'telegram_chat_id' => 'required|string|max:50',
        ];
    }

    public function storeBranch(Request $request)
    {
        return Branch::create($request->validate($this->branchRules()))->makeVisible('kiosk_key');
    }

    public function updateBranch(Request $request, Branch $branch)
    {
        $branch->update($request->validate($this->branchRules()));

        return $branch;
    }

    public function storeUser(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users',
            'password' => 'required|string|min:8',
            'branch_ids' => 'required|array|min:1',
            'branch_ids.*' => 'exists:branches,id',
        ]);
        $user = User::create($data);
        $user->branches()->sync($data['branch_ids']);

        return $user->load('branches');
    }

    public function correct(Request $request, Attendance $attendance)
    {
        $data = $request->validate(['check_out_at' => 'required|date']);
        abort_if($attendance->check_in_at->gte($data['check_out_at']), 422, 'Check-out must be after check-in');
        $attendance->update($data);

        return $attendance;
    }
}
```

**app/Http/Middleware/EnsureAdmin.php**
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureAdmin
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless($request->user()?->is_admin, 403);

        return $next($request);
    }
}
```

**routes/api.php**
```php
<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\KioskController;
use App\Http\Middleware\EnsureAdmin;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::get('/kiosk/{branch}/qr', [KioskController::class, 'qr'])->middleware('throttle:60,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AttendanceController::class, 'me']);
    Route::post('/attendance/scan', [AttendanceController::class, 'scan'])->middleware('throttle:10,1');

    Route::middleware(EnsureAdmin::class)->prefix('admin')->group(function () {
        Route::post('/branches', [AdminController::class, 'storeBranch']);
        Route::put('/branches/{branch}', [AdminController::class, 'updateBranch']);
        Route::post('/users', [AdminController::class, 'storeUser']);
        Route::put('/attendances/{attendance}', [AdminController::class, 'correct']);
    });
});
```

**database/seeders/DatabaseSeeder.php** (change values first)
```php
<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $branch = Branch::create([
            'name' => 'Head Office',
            'latitude' => 13.7563,
            'longitude' => 100.5018,
            'radius_m' => 100,
            'telegram_chat_id' => '-1000000000000',
        ]);

        $password = str()->password(16);
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => $password]);
        $admin->forceFill(['is_admin' => true])->save();
        $admin->branches()->attach($branch);

        $this->command->info("Admin password: $password");
        $this->command->info("Kiosk URL: /kiosk/{$branch->id}#{$branch->kiosk_key}");
    }
}
```

```bash
php artisan migrate --seed
```
