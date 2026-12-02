<?php

namespace App\Http\Controllers;

use App\Models\Lector;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (Auth::attempt($credentials)) {
            $request->session()->regenerate();

            // ✅ Redirigir según el rol
            if (auth()->user()->role == 'admin') {
                return redirect()->intended('dashboard')->with('success', '¡Bienvenido Administrador!');
            } else {
                // Los lectores van directo a sus reservas
                return redirect()->intended('reservas')->with('success', '¡Bienvenido a la Biblioteca!');
            }
        }

        return back()->withErrors(['email' => 'Las credenciales no coinciden.']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:6|confirmed',
        ]);

        $nombreCompleto = preg_split('/\s+/', trim($validated['name']), 2);
        $nombre = $nombreCompleto[0];
        $apellido = $nombreCompleto[1] ?? 'No especificado';

        $user = DB::transaction(function () use ($validated, $nombre, $apellido) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role' => 'lector',
            ]);

            Lector::firstOrCreate(
                ['email' => $validated['email']],
                ['nombre' => $nombre, 'apellido' => $apellido]
            );

            return $user;
        });

        Auth::login($user);

        return redirect()->route('libros.index')->with('success', '¡Bienvenido a la biblioteca! Tu cuenta ha sido creada.');
    }
}
