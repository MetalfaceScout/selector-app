<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class GuestSessionController extends Controller
{
    /**
     * Create a throwaway guest account and sign it in.
     */
    public function store(Request $request): RedirectResponse
    {
        $guest = User::forceCreate([
            'name' => 'Guest '.Str::upper(Str::random(5)),
            'email' => Str::uuid().'@guest.invalid',
            'password' => Str::random(40),
            'temp' => true,
        ]);

        Auth::login($guest);

        $request->session()->regenerate();

        return to_route('selector');
    }
}
