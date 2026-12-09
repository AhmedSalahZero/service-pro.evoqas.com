<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    public const MESSAGE = 'Reset Link has been sent to your email – if you do not receive please make sure you type your email correctly';

    /**
     * Display the password reset link request view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/ForgotPassword', [
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming password reset link request.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        // The email is only sent when the address belongs to a user, but the
        // answer is the SAME for every address. A stranger must not be able to
        // use this page to learn who has an account (finding F13).
        Password::sendResetLink($request->only('email'));

        return back()->with('status', self::MESSAGE);
    }
}
