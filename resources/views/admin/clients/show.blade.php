@extends('adminlte::page')

@section('title', "Detalhes do Cliente {$client->name}")

@section('content_header')
    <h1>Detalhes do Cliente <b>{{ $client->name }}</b></h1>
@stop

@section('content')
    <div class="card">
        <div class="card-body">
            <ul>
                <li>
                    <strong>Email: </strong> {{ $client->email }}
                </li>
                 <li>
                    <strong>Turma: </strong>  {{ $client->class }}
                </li>
                 <li>
                    <strong>Data da Compra: </strong> {{ \Carbon\Carbon::parse($client->created_at)->format('d/m/Y') }}
                </li>
                
                <li>
                    <strong>Expira em : </strong> {{ \Carbon\Carbon::parse($client->expireAt)->format('d/m/Y') }}
                </li>
                <li>
                    <strong>Nome da Mãe: </strong> {{ $client->name }}
                </li>
                <li>
                    <strong>Nome do Bebê: </strong> {{ $client->nameBaby }}
                </li>
                <li>
                    <strong>Sexo do Bebê: </strong> {{ $client->sexBaby }}
                </li>
                <li>
                    <strong>Data de Nascimento do Bebê: </strong> @if(!$client->birthBaby==Null) {{ 
                         \Carbon\Carbon::parse($client->birthBaby)->format('d/m/Y')
                         }}
                         @endif
                </li>
            </ul>

            @if (session('senha_temporaria'))
            <div class="alert alert-warning">
                Senha temporária: <strong>{{ session('senha_temporaria') }}</strong><br>
                Repasse à mãe e peça para trocar no primeiro acesso. Ela não será mostrada de novo.
            </div>
            @endif
            <a class='btn btn-warning' href='{{route('clients.reset', $client->id)}}'
               onclick="return confirm('Gerar uma nova senha temporária para esta mãe? A senha atual deixa de funcionar.')">Resetar Senha</a>

            <form action="{{ route('clients.destroy', $client->id) }}" method="POST">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger"><i class="fas fa-trash"></i> DELETAR o Cliente {{ $client->email }}</button>
            </form>
        </div>
    </div>
@endsection