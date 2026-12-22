<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Completar registo — Aduaneiro</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-gray-100 text-gray-900">
    <main class="mx-auto max-w-lg px-6 py-12">
        <h1 class="text-2xl font-bold">Completar o registo</h1>
        <p class="mt-3 text-gray-600">Olá, {{ auth()->user()->name }}. Preenche os dados da tua empresa para começar.</p>
        <x-validation-errors class="mt-4 text-red-700" />
        <form action="{{ route('honga.registo.store') }}" method="post" class="mt-6 space-y-5 rounded-lg bg-white p-6 shadow">
            @csrf
            <label class="block">Nome da empresa
                <input name="empresa" value="{{ old('empresa') }}" required maxlength="255" class="mt-1 block w-full rounded border-gray-300">
            </label>
            <label class="block">NIF
                <input name="nif" value="{{ old('nif') }}" required maxlength="20" inputmode="numeric" pattern="([0-9]{10}|[0-9]{9}[a-zA-Z]{2}[0-9]{3})" class="mt-1 block w-full rounded border-gray-300">
            </label>
            <label class="block">Endereço
                <input name="endereco" value="{{ old('endereco') }}" required maxlength="500" class="mt-1 block w-full rounded border-gray-300">
            </label>
            @if(config('honga.services_url'))
                @if($centralError)<p role="alert" class="text-red-700">{{ $centralError }}</p>@endif
                @include('integracoes.dados-ligacao')
            @endif
            <button class="w-full rounded bg-blue-700 px-4 py-3 font-semibold text-white">Começar</button>
        </form>
        <form action="{{ route('logout') }}" method="post" class="mt-5">
            @csrf
            <button class="text-blue-700 underline">Sair da conta</button>
        </form>
    </main>
</body>
</html>
