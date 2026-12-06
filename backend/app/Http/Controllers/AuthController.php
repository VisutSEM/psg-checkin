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
        $data = $request->validate([
            'login' => 'required_without:email|string|max:255',
            'email' => 'required_without:login|string|max:255',
            'password' => 'required|string',
        ]);

        $identifier = trim($data['login'] ?? $data['email']);

        if (str_contains($identifier, '@')) {
            $user = User::where('email', $identifier)->first();
        } else {
            $phone = User::normalizePhone($identifier);
            $user = $phone ? User::where('phone', $phone)->first() : null;
        }

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $user->is_active) {
            throw ValidationException::withMessages(['login' => 'Wrong email/phone or password']);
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
