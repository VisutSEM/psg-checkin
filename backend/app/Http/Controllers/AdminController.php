<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $request->merge(['phone' => User::normalizePhone($request->input('phone'))]);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9]{6,20}$/', Rule::unique('users')->ignore($user->id)],
            'password' => [$user->exists ? 'nullable' : 'required', 'string', 'min:8'],
            'position' => 'nullable|string|max:255',
            'role' => ['required', Rule::in($this->manageable($request))],
            'is_active' => 'required|boolean',
            'branch_ids' => 'nullable|array',
            'branch_ids.*' => 'integer|exists:branches,id',
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
            'remove_avatar' => 'nullable|boolean',
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $oldAvatar = $user->avatar;
        $newAvatar = null;
        $removeAvatar = $request->boolean('remove_avatar');

        if ($request->hasFile('avatar')) {
            $newAvatar = $request->file('avatar')->store('avatars', 'public');
            $data['avatar'] = $newAvatar;
        } elseif ($removeAvatar) {
            $data['avatar'] = null;
        } else {
            unset($data['avatar']);
        }

        try {
            DB::transaction(function () use ($user, $data) {
                $user->fill($data);
                $user->role = $data['role'];
                $revoke = $user->exists && $user->isDirty(['password', 'role', 'is_active']);
                $user->save();
                $user->branches()->sync($data['branch_ids'] ?? []);

                if ($revoke) {
                    $user->tokens()->delete();
                }
            });
        } catch (\Throwable $e) {
            if ($newAvatar) {
                Storage::disk('public')->delete($newAvatar);
            }
            throw $e;
        }

        if ($oldAvatar && ($newAvatar || $removeAvatar)) {
            Storage::disk('public')->delete($oldAvatar);
        }

        return $user->load('branches:id,name');
    }

    public function avatar(string $file)
    {
        $path = 'avatars/' . basename($file);
        abort_unless(Storage::disk('public')->exists($path), 404);

        return Storage::disk('public')->response($path, null, [
            'Cache-Control' => 'public, max-age=86400',
        ]);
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
