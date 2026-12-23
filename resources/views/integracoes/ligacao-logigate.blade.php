@php
    $state = data_get($integration?->config, 'ligacao_estado', 'por_ligar');
    $states = [
        'activa' => ['Empresa ligada', 'A ligação ao Logigate está activa. Pode continuar para os processos da sua empresa.', '✓'],
        'pendente' => ['A aguardar aceitação', 'O administrador da empresa precisa de aceitar o pedido e escolher o estabelecimento. A ligação será actualizada quando recebermos a confirmação.', '↗'],
        'recusada' => ['Pedido não aceite', 'O pedido de ligação foi recusado. Consulte o motivo e, se necessário, envie um novo pedido.', '!'],
        'expirada' => ['O pedido expirou', 'O prazo de aceitação terminou. Pode enviar um novo pedido para ligar a empresa.', '↻'],
        'por_ligar' => ['Vamos ligar a sua empresa', 'Confirme os dados abaixo para ligar a empresa ao Logigate.', '↗'],
    ];
    [$stateTitle, $stateDescription, $stateIcon] = $states[$state] ?? $states['por_ligar'];
@endphp
<x-access-layout title="Ligação ao Logigate" :step="$state === 'activa' ? 3 : 2">
    <div class="provider-brand"><img src="{{ asset('images/brands/honga-yetu.webp') }}" alt="Honga Yetu" width="122" height="77"><span>A SUA EMPRESA<br>LIGADA AO LOGIGATE</span></div>
    <span class="eyebrow">LIGAÇÃO DA EMPRESA</span><h1>{{ $state === 'activa' ? 'Tudo pronto para continuar.' : 'Falta pouco para começar.' }}</h1>
    <div class="company-summary"><strong>{{ $empresa->Empresa }}</strong><span>NIF {{ $empresa->NIF }}</span></div>
    <x-validation-errors role="alert" />
    @if(session('status'))<p role="status" class="notice notice--success">{{ session('status') }}</p>@endif
    @if($error)<p role="alert" class="notice notice--error">{{ $error }}</p>@endif
    <div class="connection-state {{ $state === 'pendente' ? 'connection-state--pending' : '' }} {{ in_array($state, ['recusada', 'expirada']) ? 'connection-state--error' : '' }}" role="status"><span class="state-icon" aria-hidden="true">{{ $stateIcon }}</span><div><strong>{{ $stateTitle }}</strong><p>{{ $stateDescription }}</p></div></div>
    @if($integration?->ultimo_erro)<p class="notice notice--error">{{ $integration->ultimo_erro }}</p>@endif
    @if($state !== 'activa')
    <form method="post" action="{{ route('honga.ligacao.store') }}" class="account-form">@csrf
        @if(!data_get($integration?->config, 'ligacao_pedido')) @include('integracoes.dados-ligacao') @endif
        @if(in_array($state, ['recusada', 'expirada']))<input type="hidden" name="renovar" value="1">@endif
        <button class="primary-button" type="submit">{{ in_array($state, ['recusada', 'expirada']) ? 'Enviar novo pedido' : (data_get($integration?->config, 'ligacao_pedido') ? 'Verificar pedido' : 'Ligar empresa') }} <span aria-hidden="true">→</span></button>
    </form>
    <div class="button-row"><a class="secondary-button" href="{{ route('dashboard') }}">Continuar no Logigate</a><a class="secondary-button" href="{{ route('billing.plans') }}">Ver planos</a></div>
    @else
    <a class="primary-button" href="{{ route('dashboard') }}">Entrar na empresa <span aria-hidden="true">→</span></a>
    <p class="form-caption"><a class="text-link" href="{{ route('billing.plans') }}">Consultar planos e subscrição</a></p>
    @endif
</x-access-layout>
