<?php

namespace App\Http\Controllers;

use App\Models\InvitationCode;
use App\Models\User;
use App\Support\RecaptchaConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use ReCaptcha\ReCaptcha;

class AuthController extends Controller
{
    public function showRegister()
    {
        return redirect('/?staff_register=1');
    }

    public function register(Request $request)
    {
        $rules = [
            'invitation_code' => 'required|string|exists:invitation_codes,code',
            'agreed_to_privacy' => 'accepted',
        ];

        if (RecaptchaConfig::isEnabled()) {
            $rules['g-recaptcha-response'] = 'required|string';
        }

        $request->validate($rules);

        if (RecaptchaConfig::isEnabled()) {
            $recaptcha = new ReCaptcha(RecaptchaConfig::secretKey());
            $response = $recaptcha->verify(
                $request->input('g-recaptcha-response'),
                $request->ip()
            );

            if (! $response->isSuccess()) {
                throw ValidationException::withMessages([
                    'g-recaptcha-response' => 'Проверка reCAPTCHA не пройдена',
                ]);
            }
        }

        $invite = InvitationCode::where('code', $request->invitation_code)->first();

        if (! $invite || ! $invite->isValid()) {
            throw ValidationException::withMessages([
                'invitation_code' => 'Код недействителен или уже использован',
            ]);
        }

        $user = User::create([
            'name' => $invite->username,
            'email' => $invite->username.'@'.str_replace(' ', '', $invite->organization->name).'.local',
            'password' => null,
            'role' => 'medical_staff',
            'organization_id' => $invite->organization_id,
            'invited_by' => $invite->created_by,
            'agreed_to_privacy' => true,
        ]);

        $invite->update(['used' => true]);

        Auth::login($user);

        return redirect('/')->with('success', 'Регистрация успешна! Добро пожаловать!');
    }

    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'password' => 'required|string',
        ]);

        $user = User::where('name', $request->name)->first();

        if (! $user || ! $user->password || ! Hash::check($request->password, $user->password)) {
            throw ValidationException::withMessages([
                'name' => 'Неверные учётные данные',
            ]);
        }

        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'is_blocked') && $user->isBlocked()) {
            throw ValidationException::withMessages([
                'name' => 'Учётная запись заблокирована администратором',
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended('/');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
