<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use RealRashid\SweetAlert\Facades\Alert;

class AuthController extends Controller
{
  public function showLogin()
  {
    return view('auth.login');
  }

  public function login(Request $request)
  {
    $credentials = $request->validate([
      'username' => ['required', 'string'],
      'password' => ['required', 'string'],
    ]);

    if (Auth::attempt([
      'user_name' => $credentials['username'],
      'password' => $credentials['password'],
      'is_active' => 1,
    ])) {
      $request->session()->regenerate();
      return redirect()->intended(route('dashboard'));
    }

    return back()->withErrors([
      'username' => 'Invalid username or password, or account is inactive.',
    ])->onlyInput('username');
  }

  public function logout(Request $request)
  {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
  }

  public function forgotPassword()
  {
    return view('auth.forgot-password');
  }

  public function sendResetLink(Request $request)
  {
    // Unauthenticated direct password reset is disabled to prevent account takeover.
    Alert::warning(
      'Reset Password Dinonaktifkan',
      'Silakan hubungi Administrator (ADM) / tim IT untuk mereset password akun Anda.'
    );

    return redirect()->route('forgot.password');
  }
}
