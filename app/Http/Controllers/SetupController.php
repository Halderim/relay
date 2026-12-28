<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompleteSetupRequest;
use App\Setup\Setup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SetupController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('setup/Setup', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(CompleteSetupRequest $request, Setup $setup): RedirectResponse
    {
        $owner = $setup->complete($request->setupInput());

        Auth::login($owner);
        $request->session()->regenerate();
        // The password was just chosen: setting up two-factor authentication, which the
        // Admin Panel asks of the Owner by default, needn't ask for it again.
        $request->session()->passwordConfirmed();

        return redirect('/admin');
    }
}
