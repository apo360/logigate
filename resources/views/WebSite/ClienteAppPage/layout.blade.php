<!doctype html>
<html lang="pt-AO">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#061f40">
    <title>@yield('title', 'Painel') · Portal do Cliente | LogiGate</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/website/cliente-portal.css') }}?v=1">
</head>
<body>
<a class="skip-link" href="#conteudo">Saltar para o conteúdo</a>
<div class="portal-shell">
    <aside class="portal-sidebar" aria-label="Navegação do portal">
        <a class="portal-brand" href="{{ route('cliente.portal.dashboard') }}"><span class="brand-symbol" aria-hidden="true">L<span>↗</span></span><span>LogiGate<small>PORTAL DO CLIENTE</small></span></a>
        <div class="sidebar-company"><span class="sidebar-label">ACOMPANHADO POR</span><strong>{{ $portal->empresas?->Empresa ?? 'A sua empresa' }}</strong></div>
        <nav class="portal-nav" aria-label="Menu principal">
            <a href="{{ route('cliente.portal.dashboard') }}" @if(request()->routeIs('cliente.portal.dashboard')) aria-current="page" @endif>@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'grid']) Painel geral</a>
            <a href="{{ route('cliente.portal.processos.index') }}" @if(request()->routeIs('cliente.portal.processos.*')) aria-current="page" @endif>@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'box']) Meus processos</a>
            <a href="{{ route('cliente.portal.documentos.index') }}" @if(request()->routeIs('cliente.portal.documentos.*')) aria-current="page" @endif>@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'file']) Documentos</a>
            <a href="{{ route('cliente.portal.licenciamentos.rastreamento') }}">@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'search']) Consultar licenciamento</a>
        </nav>
        <div class="sidebar-bottom"><div class="sidebar-help"><strong>Precisa de ajuda?</strong><p>Contacte a empresa ou o despachante que acompanha a sua operação.</p></div>
            <form method="POST" action="{{ route('cliente.portal.logout') }}">@csrf<button class="logout-button" type="submit">@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'logout']) Terminar sessão</button></form>
        </div>
    </aside>
    <div class="portal-workspace">
        <header class="portal-topbar"><span class="workspace-label">Área do cliente <span>/</span> @yield('title', 'Painel')</span><div class="customer-identity"><span class="customer-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($customer->CompanyName ?: $portal->username, 0, 1)) }}</span><div><strong>{{ $customer->CompanyName ?: $portal->username }}</strong><small>Acesso do cliente</small></div></div></header>
        <main id="conteudo" class="portal-main" tabindex="-1">
            @if(session('status'))<div class="notice" role="status">{{ session('status') }}</div>@endif
            @if(session('error'))<div class="notice notice-error" role="alert">{{ session('error') }}</div>@endif
            @yield('content')
        </main>
        <footer class="portal-footer"><span>© {{ date('Y') }} LogiGate</span><span>O seu espaço de acompanhamento</span></footer>
    </div>
</div>
</body>
</html>
