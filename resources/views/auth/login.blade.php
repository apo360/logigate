<x-access-layout title="Entrar na plataforma" :step="1">
    <div class="provider-brand"><img src="{{ asset('images/brands/honga-yetu.webp') }}" alt="Honga Yetu" width="122" height="77"><span>A SUA CONTA<br>DE ACESSO</span></div>
    <span class="eyebrow">BEM-VINDO AO LOGIGATE</span>
    <h1>Aceda à sua operação.</h1>
    <p class="intro">Entre com a sua conta Honga Yetu para continuar a gerir os processos, os documentos e a equipa da sua empresa.</p>
    @if(session('status'))<div role="status" class="notice notice--success">{{ session('status') }}</div>@endif
    <x-validation-errors role="alert" />
    @if(config('honga.url') && config('honga.client_id'))
        <a href="{{ route('honga.redirect') }}" class="primary-button sso-button">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M7 10V7a5 5 0 0 1 10 0v3M6 10h12v11H6z"/><path d="M12 14v3"/></svg>
            <span class="button-label">Entrar com a Honga Yetu</span><span class="button-arrow" aria-hidden="true">→</span>
        </a>
        <p class="access-note"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m12 3 8 3v6c0 5-8 9-8 9s-8-4-8-9V6z"/><path d="m8 12 3 3 5-6"/></svg><span>Escolha a sua conta na Honga Yetu. Depois, regressa ao Logigate para continuar.</span></p>
    @elseif(!config('honga.local_login'))
        <p role="alert" class="notice notice--error">A entrada pela Honga Yetu está temporariamente indisponível. Tente novamente mais tarde.</p>
    @endif
    @if(config('honga.local_login'))
        @if(config('honga.url') && config('honga.client_id'))<div class="section-divider">ou use o acesso local</div>@endif
        <form method="post" action="{{ route('login') }}" class="account-form">@csrf
            <label class="field" for="email">Email<input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username" placeholder="nome@empresa.ao"></label>
            <div class="field"><div class="field-header"><label for="password">Palavra-passe</label><a href="{{ route('password.request') }}">Esqueci a palavra-passe</a></div><input id="password" type="password" name="password" required autocomplete="current-password" placeholder="A sua palavra-passe"></div>
            <label class="remember-label"><input type="checkbox" name="remember">Manter sessão iniciada</label>
            <button class="primary-button" type="submit">Entrar</button>
        </form>
    @endif
    <div class="section-divider">OUTRO ACESSO</div>
    <a href="{{ route('cliente.portal.login') }}" class="portal-link"><span>Portal do cliente<small>Consulte os processos e documentos partilhados consigo.</small></span><span aria-hidden="true">↗</span></a>
</x-access-layout>
