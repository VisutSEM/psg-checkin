# Task 9: Web admin

Do this after Task 8. It adds `/admin` to the same frontend. Files with an existing path **replace** the old file.

| Action | Admin | HR |
|---|---|---|
| Manage HR accounts | yes | no |
| Manage staff and assign branches | yes | yes |
| Create / edit branches, QR screen | yes | no |
| Correct attendance (API) | yes | yes |

Accounts are deactivated, not deleted, so attendance history stays.

## Backend (`backend/`)

**database/migrations/2026_12_05_000002_add_roles_to_users.php**
```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 10)->default('staff');
            $t->boolean('is_active')->default(true);
        });
        DB::table('users')->where('is_admin', true)->update(['role' => 'admin']);
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_admin'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_admin')->default(false));
        DB::table('users')->where('role', 'admin')->update(['is_admin' => true]);
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['role', 'is_active']));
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

    // role is not fillable: it is set explicitly after permission checks.
    protected $fillable = ['name', 'email', 'password', 'is_active'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'is_active' => 'boolean'];
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class);
    }
}
```

**database/seeders/DatabaseSeeder.php** (for new installs; do not re-run on existing data)
```php
<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = str()->password(16);
        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => $password]);
        $admin->role = 'admin';
        $admin->save();

        $this->command->info("Admin password: $password");
    }
}
```

**app/Http/Middleware/EnsureRole.php** (delete `EnsureAdmin.php`)
```php
<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles)
    {
        abort_unless(in_array($request->user()?->role, $roles, true), 403);

        return $next($request);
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

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            throw ValidationException::withMessages(['email' => 'Wrong email or password']);
        }

        return [
            'token' => $user->createToken('pwa', ['*'], now()->addDays(30))->plainTextToken,
            'role' => $user->role,
        ];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    private function manageable(Request $request): array
    {
        return $request->user()->role === 'admin' ? ['hr', 'staff'] : ['staff'];
    }

    public function users(Request $request)
    {
        return User::with('branches:id,name')
            ->whereIn('role', $this->manageable($request))
            ->orderBy('name')
            ->get();
    }

    public function storeUser(Request $request)
    {
        return $this->saveUser($request, new User);
    }

    public function updateUser(Request $request, User $user)
    {
        abort_unless(in_array($user->role, $this->manageable($request), true), 403);

        return $this->saveUser($request, $user);
    }

    private function saveUser(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'password' => [$user->exists ? 'nullable' : 'required', 'string', 'min:8'],
            'role' => ['required', Rule::in($this->manageable($request))],
            'is_active' => 'required|boolean',
            'branch_ids' => 'present|array',
            'branch_ids.*' => 'integer|exists:branches,id',
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        DB::transaction(function () use ($user, $data) {
            $user->fill($data);
            $user->role = $data['role'];
            $revoke = $user->exists && $user->isDirty(['password', 'role', 'is_active']);
            $user->save();
            $user->branches()->sync($data['branch_ids']);

            if ($revoke) {
                $user->tokens()->delete();
            }
        });

        return $user->load('branches:id,name');
    }

    public function branches(Request $request)
    {
        $branches = Branch::orderBy('name')->get();

        return $request->user()->role === 'admin' ? $branches->makeVisible('kiosk_key') : $branches;
    }

    private function branchData(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'radius_m' => 'required|integer|between:20,1000',
            'telegram_chat_id' => 'required|string|max:50',
        ]);
    }

    public function storeBranch(Request $request)
    {
        return Branch::create($this->branchData($request))->makeVisible('kiosk_key');
    }

    public function updateBranch(Request $request, Branch $branch)
    {
        $branch->update($this->branchData($request));

        return $branch->makeVisible('kiosk_key');
    }

    /** Use when a kiosk link leaks: old link and old QR codes stop working. */
    public function resetKiosk(Branch $branch)
    {
        $branch->forceFill([
            'kiosk_key' => bin2hex(random_bytes(32)),
            'qr_secret' => bin2hex(random_bytes(32)),
        ])->save();

        return $branch->makeVisible('kiosk_key');
    }

    public function correct(Request $request, Attendance $attendance)
    {
        abort_unless(in_array($attendance->user->role, $this->manageable($request), true), 403);
        $data = $request->validate(['check_out_at' => 'required|date']);
        abort_if($attendance->check_in_at->gte($data['check_out_at']), 422, 'Check-out must be after check-in');
        $attendance->update($data);

        return $attendance->withoutRelations();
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
            'role' => $request->user()->role,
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

**routes/api.php**
```php
<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\KioskController;
use App\Http\Middleware\EnsureRole;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1');
Route::get('/kiosk/{branch}/qr', [KioskController::class, 'qr'])->middleware('throttle:60,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AttendanceController::class, 'me']);
    Route::post('/attendance/scan', [AttendanceController::class, 'scan'])->middleware('throttle:10,1');

    Route::prefix('admin')->group(function () {
        Route::middleware(EnsureRole::class . ':admin,hr')->group(function () {
            Route::get('/users', [AdminController::class, 'users']);
            Route::post('/users', [AdminController::class, 'storeUser']);
            Route::put('/users/{user}', [AdminController::class, 'updateUser']);
            Route::get('/branches', [AdminController::class, 'branches']);
            Route::put('/attendances/{attendance}', [AdminController::class, 'correct']);
        });

        Route::middleware(EnsureRole::class . ':admin')->group(function () {
            Route::post('/branches', [AdminController::class, 'storeBranch']);
            Route::put('/branches/{branch}', [AdminController::class, 'updateBranch']);
            Route::post('/branches/{branch}/reset-kiosk', [AdminController::class, 'resetKiosk']);
        });
    });
});
```

**tests/Feature/AdminTest.php**
```php
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function actingRole(string $role): void
    {
        $user = User::factory()->create();
        $user->role = $role;
        $user->save();
        Sanctum::actingAs($user);
    }

    private function payload(string $role): array
    {
        return [
            'name' => 'New', 'email' => 'new@example.com', 'password' => 'secret-123',
            'role' => $role, 'is_active' => true, 'branch_ids' => [],
        ];
    }

    public function test_staff_cannot_open_admin(): void
    {
        $this->actingRole('staff');
        $this->getJson('/api/admin/users')->assertForbidden();
    }

    public function test_hr_cannot_create_hr_or_branch(): void
    {
        $this->actingRole('hr');
        $this->postJson('/api/admin/users', $this->payload('hr'))->assertStatus(422);
        $this->postJson('/api/admin/branches', [])->assertForbidden();
    }

    public function test_admin_can_create_hr(): void
    {
        $this->actingRole('admin');
        $this->postJson('/api/admin/users', $this->payload('hr'))->assertSuccessful();
        $this->assertDatabaseHas('users', ['email' => 'new@example.com', 'role' => 'hr']);
    }
}
```

## Frontend (`frontend/`)

**src/main.js**
```js
import { createApp } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import Login from './views/Login.vue'
import Scan from './views/Scan.vue'
import Kiosk from './views/Kiosk.vue'
import Admin from './views/admin/Admin.vue'

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: Scan, meta: { auth: true } },
    { path: '/admin', component: Admin, meta: { auth: true } },
    { path: '/login', component: Login },
    { path: '/kiosk/:id', component: Kiosk },
  ],
})

router.beforeEach((to) => (to.meta.auth && !localStorage.getItem('token') ? '/login' : true))

createApp(App).use(router).mount('#app')
```

**src/views/Login.vue**
```vue
<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api'

const router = useRouter()
const email = ref('')
const password = ref('')
const error = ref('')

async function login() {
  error.value = ''
  try {
    const { token, role } = await api('/login', { method: 'POST', body: { email: email.value, password: password.value } })
    localStorage.setItem('token', token)
    router.push(role === 'staff' ? '/' : '/admin')
  } catch (e) {
    error.value = e.message
  }
}
</script>

<template>
  <h1>PSG-Checkin</h1>
  <form @submit.prevent="login">
    <input v-model="email" type="email" placeholder="Email" required />
    <input v-model="password" type="password" placeholder="Password" required />
    <button>Log in</button>
  </form>
  <p class="error">{{ error }}</p>
</template>
```

**src/views/admin/Admin.vue**
```vue
<script setup>
import { onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../../api'
import Users from './Users.vue'
import Branches from './Branches.vue'

const router = useRouter()
const role = ref('')
const tab = ref('staff')

onMounted(async () => {
  const me = await api('/me')
  if (me.role === 'staff') return router.replace('/')
  role.value = me.role
})

async function logout() {
  await api('/logout', { method: 'POST' }).catch(() => {})
  localStorage.removeItem('token')
  router.push('/login')
}
</script>

<template>
  <div v-if="role" class="admin">
    <nav>
      <button @click="tab = 'staff'">Staff</button>
      <button v-if="role === 'admin'" @click="tab = 'hr'">HR</button>
      <button v-if="role === 'admin'" @click="tab = 'branches'">Branches</button>
      <button v-if="role === 'hr'" @click="router.push('/')">My check-in</button>
      <button @click="logout">Log out</button>
    </nav>
    <Branches v-if="tab === 'branches'" />
    <Users v-else :key="tab" :role="tab" />
  </div>
</template>

<style>
main:has(.admin) { max-width: 960px; }
.admin { text-align: left; }
.admin nav { display: flex; flex-wrap: wrap; gap: 6px; }
.admin nav button { width: auto; }
.admin table { width: 100%; border-collapse: collapse; }
.admin th, .admin td { border-bottom: 1px solid #ddd; padding: 8px; }
.admin .scroll { overflow-x: auto; }
.admin label { display: flex; gap: 8px; align-items: center; }
.admin input[type='checkbox'] { width: auto; }
</style>
```

**src/views/admin/Users.vue** (staff and HR, with branch assignment)
```vue
<script setup>
import { onMounted, ref } from 'vue'
import { api } from '../../api'

const props = defineProps({ role: { type: String, required: true } })
const users = ref([])
const branches = ref([])
const form = ref(null)
const search = ref('')
const error = ref('')

async function load() {
  try {
    const [u, b] = await Promise.all([api('/admin/users'), api('/admin/branches')])
    users.value = u.filter((x) => x.role === props.role)
    branches.value = b
  } catch (e) {
    error.value = e.message
  }
}

const matches = (u) => `${u.name} ${u.email}`.toLowerCase().includes(search.value.toLowerCase())

function edit(user) {
  error.value = ''
  form.value = user
    ? { ...user, password: '', branch_ids: user.branches.map((b) => b.id) }
    : { name: '', email: '', password: '', role: props.role, is_active: true, branch_ids: [] }
}

async function save() {
  const { id } = form.value
  try {
    await api(id ? `/admin/users/${id}` : '/admin/users', { method: id ? 'PUT' : 'POST', body: form.value })
    form.value = null
    error.value = ''
    await load()
  } catch (e) {
    error.value = e.message
  }
}

onMounted(load)
</script>

<template>
  <h2>{{ role === 'hr' ? 'HR' : 'Staff' }}</h2>
  <p class="error">{{ error }}</p>

  <form v-if="form" @submit.prevent="save">
    <input v-model="form.name" placeholder="Name" required />
    <input v-model="form.email" type="email" placeholder="Email" required />
    <input v-model="form.password" type="password" minlength="8" autocomplete="new-password"
      :placeholder="form.id ? 'New password (optional)' : 'Password'" :required="!form.id" />
    <h3>Branches</h3>
    <label v-for="b in branches" :key="b.id">
      <input v-model="form.branch_ids" type="checkbox" :value="b.id" /> {{ b.name }}
    </label>
    <label><input v-model="form.is_active" type="checkbox" /> Active</label>
    <button>Save</button>
    <button type="button" @click="form = null">Cancel</button>
  </form>

  <template v-else>
    <button @click="edit()">Add</button>
    <input v-model="search" placeholder="Search" />
    <div class="scroll">
      <table>
        <tr><th>Name</th><th>Email</th><th>Branches</th><th>Status</th><th></th></tr>
        <tr v-for="u in users.filter(matches)" :key="u.id">
          <td>{{ u.name }}</td>
          <td>{{ u.email }}</td>
          <td>{{ u.branches.map((b) => b.name).join(', ') || '-' }}</td>
          <td>{{ u.is_active ? 'Active' : 'Inactive' }}</td>
          <td><button @click="edit(u)">Edit</button></td>
        </tr>
      </table>
    </div>
  </template>
</template>
```

**src/views/admin/Branches.vue**
```vue
<script setup>
import { onMounted, ref } from 'vue'
import { api } from '../../api'

const branches = ref([])
const form = ref(null)
const message = ref('')

const load = async () => (branches.value = await api('/admin/branches'))
const kioskUrl = (b) => `${location.origin}/kiosk/${b.id}#${b.kiosk_key}`

async function run(task) {
  message.value = ''
  try {
    await task()
  } catch (e) {
    message.value = e.message
  }
}

function edit(branch) {
  form.value = branch ? { ...branch } : { name: '', latitude: '', longitude: '', radius_m: 100, telegram_chat_id: '' }
}

const useMyLocation = () =>
  navigator.geolocation.getCurrentPosition(
    ({ coords }) => {
      form.value.latitude = coords.latitude.toFixed(7)
      form.value.longitude = coords.longitude.toFixed(7)
    },
    () => (message.value = 'Please allow location access'),
    { enableHighAccuracy: true },
  )

const save = () =>
  run(async () => {
    const { id } = form.value
    await api(id ? `/admin/branches/${id}` : '/admin/branches', { method: id ? 'PUT' : 'POST', body: form.value })
    form.value = null
    await load()
  })

const copy = (b) =>
  run(async () => {
    await navigator.clipboard.writeText(kioskUrl(b))
    message.value = 'Kiosk link copied'
  })

const reset = (b) =>
  run(async () => {
    if (!confirm(`Reset QR for ${b.name}? The old kiosk link will stop working.`)) return
    await api(`/admin/branches/${b.id}/reset-kiosk`, { method: 'POST' })
    await load()
  })

onMounted(() => run(load))
</script>

<template>
  <h2>Branches</h2>
  <p>{{ message }}</p>

  <form v-if="form" @submit.prevent="save">
    <input v-model="form.name" placeholder="Branch name" required />
    <input v-model="form.latitude" type="number" step="any" placeholder="Latitude" required />
    <input v-model="form.longitude" type="number" step="any" placeholder="Longitude" required />
    <button type="button" @click="useMyLocation">Use my current location</button>
    <input v-model.number="form.radius_m" type="number" min="20" max="1000" placeholder="Radius (m)" required />
    <input v-model="form.telegram_chat_id" placeholder="Telegram chat ID" required />
    <button>Save</button>
    <button type="button" @click="form = null">Cancel</button>
  </form>

  <template v-else>
    <button @click="edit()">Add branch</button>
    <div class="scroll">
      <table>
        <tr><th>Name</th><th>Radius</th><th>QR screen</th><th></th></tr>
        <tr v-for="b in branches" :key="b.id">
          <td>{{ b.name }}</td>
          <td>{{ b.radius_m }} m</td>
          <td>
            <a :href="kioskUrl(b)" target="_blank" rel="noopener">Open</a>
            <button @click="copy(b)">Copy link</button>
            <button @click="reset(b)">Reset</button>
          </td>
          <td><button @click="edit(b)">Edit</button></td>
        </tr>
      </table>
    </div>
  </template>
</template>
```

## Run
```bash
cd backend && rm app/Http/Middleware/EnsureAdmin.php && php artisan migrate && php artisan test
cd ../frontend && npm run build
```

## Branch QR
1. Branches → Add branch.
2. Click **Open** (or copy the link) on the screen or tablet at that branch.
3. The QR changes every 30 seconds. Do not share the kiosk link with staff.
4. Staff tab → Edit → tick the branches → Save.
