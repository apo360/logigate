<!DOCTYPE html>
<html lang="pt"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Ligação ao Logigate</title>@vite(['resources/css/app.css', 'resources/js/app.js'])</head>
<body class="bg-gray-100 text-gray-900"><main class="mx-auto max-w-xl p-8">
<h1 class="text-2xl font-bold">Ligação ao Logigate</h1><p class="my-4">{{ $empresa->Empresa }} · {{ $empresa->NIF }}</p>
<x-validation-errors class="text-red-700" />
@if(session('status'))<p role="status" class="my-4">{{ session('status') }}</p>@endif
@if($error)<p role="alert" class="my-4 text-red-700">{{ $error }}</p>@endif
<p>Estado: <strong>{{ data_get($integration?->config, 'ligacao_estado', 'por ligar') }}</strong></p>
@if($integration?->ultimo_erro)<p class="my-4">{{ $integration->ultimo_erro }}</p>@endif
@if(data_get($integration?->config, 'ligacao_estado') === 'pendente')<p class="my-4">O administrador da empresa precisa de aceitar o pedido na central e escolher o estabelecimento. A ligação será actualizada quando recebermos a confirmação.</p>@endif
@if(data_get($integration?->config, 'ligacao_estado') !== 'activa')
<form method="post" action="{{ route('honga.ligacao.store') }}" class="my-6 space-y-4 rounded bg-white p-6">@csrf
@if(!data_get($integration?->config, 'ligacao_pedido')) @include('integracoes.dados-ligacao') @endif
@if(in_array(data_get($integration?->config, 'ligacao_estado'), ['recusada', 'expirada']))<input type="hidden" name="renovar" value="1"><p>Ao continuar, será enviado um novo pedido de ligação.</p>@endif
<button class="rounded bg-blue-700 px-4 py-2 text-white">{{ data_get($integration?->config, 'ligacao_pedido') ? 'Verificar pedido' : 'Ligar empresa' }}</button>
</form>
@endif
<a class="mr-4 text-blue-700 underline" href="{{ route('dashboard') }}">Continuar</a><a class="text-blue-700 underline" href="{{ route('billing.plans') }}">Planos</a>
</main></body></html>
