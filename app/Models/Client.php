<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Notifications\ClientResetPasswordNotification;
use Illuminate\Database\Eloquent\Model;

class Client extends Authenticatable
{
    use Notifiable;

    protected $fillable = [
        'name', 'email', 'password','nameBaby','ageBaby','class',
        'sexBaby','active','expireAt','birthBaby','bonus', 'liberado', 'nome_chamado'
    ];

    // Item 09: nome usado nas telas; sem confirmação de grafia incomum, "seu bebê"
    public function nomeBebe()
    {
        if (!empty($this->nome_chamado)) {
            return $this->nome_chamado;
        }
        $primeiro = \App\Support\NomeBebe::sugerirPrimeiro($this->nameBaby);

        return $primeiro !== '' && \App\Support\NomeBebe::comum($primeiro) ? $primeiro : 'seu bebê';
    }

    // Ainda falta confirmar como chamar o bebê
    public function nomeBebePendente()
    {
        return empty($this->nome_chamado) && $this->nomeBebe() === 'seu bebê';
    }

    protected $hidden = [
        'password', 'remember_token',
    ];

    public function challenges(){
        return $this->hasMany(Challenge::class);
    }
    public function raioxs(){
        return $this->hasMany(Raiox::class);
    }

    public function sendPasswordResetNotification($token)
  {
      $this->notify(new ClientResetPasswordNotification($token));
  }

    public function doubts()
    {
        return $this->hasMany(Doubt::class);
    }

    public function analisesIndividuais()
    {
        return $this->hasMany(AnaliseIndividual::class);
    }
}
