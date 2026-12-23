@props(['title' => 'Acesso ao Logigate', 'step' => 1, 'wide' => false])
<!DOCTYPE html>
<html lang="pt-AO">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="Aceda ao Logigate com a sua conta Honga Yetu e organize a operação da sua empresa.">
    <title>{{ $title }} · Logigate</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="stylesheet" href="{{ asset('css/account-access.css') }}?v={{ filemtime(public_path('css/account-access.css')) }}">
</head>
<body class="hy-access">
    <a class="skip-link" href="#acesso">Saltar para o conteúdo</a>
    <header class="access-header">
        <a href="{{ route('home') }}" class="product-brand" aria-label="Logigate — página inicial">
            <img src="{{ asset('dist/img/LOGIGATE.png') }}" alt="" width="38" height="38">
            <span>Logi<span>Gate</span><small>GESTÃO ADUANEIRA</small></span>
        </a>
        <span class="header-note"><span class="status-dot" aria-hidden="true"></span> A sua operação começa aqui</span>
        @auth
        <form method="post" action="{{ route('logout') }}">@csrf<button class="text-link" type="submit">Sair da conta <span aria-hidden="true">↗</span></button></form>
        @endauth
    </header>
    <main class="access-main {{ $wide ? 'access-main--wide' : '' }}" id="acesso">
        <aside class="access-story" aria-label="Acesso ao Logigate">
            <div class="story-top"><span class="story-pill"><span aria-hidden="true">●</span> LOGIGATE + HONGA YETU</span><span class="story-index">01 / ACESSO</span></div>
            <div class="story-copy">
                <span class="eyebrow">DA SUA CONTA À SUA EMPRESA</span>
                <h2>A sua conta.<br> A sua equipa.<br> <em>Tudo ligado.</em></h2>
                <p>Menos passos para entrar.<br>Mais tempo para a sua operação.</p>
            </div>
            <ol class="access-steps" aria-label="Etapas do acesso">
                @foreach([1 => ['Conta Honga Yetu', 'Entre com a conta que já utiliza.'], 2 => ['A sua empresa', 'Escolha ou registe a empresa.'], 3 => ['Pronto para trabalhar', 'Aceda à sua operação no Logigate.']] as $number => [$label, $description])
                <li class="{{ (int)$step === $number ? 'is-current' : '' }} {{ (int)$step > $number ? 'is-done' : '' }}" @if((int)$step === $number) aria-current="step" @endif>
                    <span class="step-number" aria-hidden="true">{{ (int)$step > $number ? '✓' : '0'.$number }}</span>
                    <div><strong>{{ $label }}</strong><span>{{ $description }}</span></div>
                </li>
                @endforeach
            </ol>
            <div class="story-footer"><span class="story-mark" aria-hidden="true">↗</span><span>Uma ligação simples.<br>Uma operação mais organizada.</span></div>
        </aside>
        <section class="access-content" aria-label="{{ $title }}">
            <div class="access-card">
                {{ $slot }}
            </div>
            <footer class="access-footer"><a href="{{ route('home') }}">← Voltar ao início</a><a href="{{ route('home') }}#contactos">Precisa de ajuda?</a></footer>
        </section>
    </main>
    <footer class="page-footer"><span>© {{ date('Y') }} Logigate</span><span>Feito para a sua operação em Angola.</span></footer>
</body>
</html>
