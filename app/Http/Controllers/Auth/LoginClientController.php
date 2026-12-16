<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Auth;
use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;

class LoginClientController extends Controller
{
    use AuthenticatesUsers;

    public function __construct()
    {
        $this->middleware('guest:clients')->except('logout');
    }

    public function showClientLoginForm()
    {
        return view('site.auth.login');
    }

    public function clientLogin(Request $request)
    {
        $this->validate($request, [
            'email'   => 'required|email',
            'password' => 'required|min:6'
        ]);

        $client = Client::where('email', $request->email)->first();

        // Mesma resposta para e-mail inexistente e senha errada
        if (!$client || !$client->password || !Hash::check($request->password, $client->password)) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->with('message', 'Usuário ou Senha incorretos');
        }

        if (!$client->expireAt || Carbon::parse($client->expireAt)->lt(today())) {
            $data = $client->expireAt ? ' em ' . Carbon::parse($client->expireAt)->format('d/m/Y') : '';

            return back()
                ->withInput($request->only('email', 'remember'))
                ->with('message', 'Seu acesso expirou' . $data . '. Para renovar, fale com o suporte.');
        }

        if ($client->active != 1) {
            return back()
                ->withInput($request->only('email', 'remember'))
                ->with('message', 'Seu acesso está desativado. Fale com o suporte.');
        }

        Auth::guard('clients')->login($client, $request->get('remember'));
        $request->session()->regenerate();

        return redirect()->intended('/desafios');
    }

    public function logout(Request $request)
    {
        $this->guard()->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return $this->loggedOut($request) ?: redirect('/login');
    }
}
