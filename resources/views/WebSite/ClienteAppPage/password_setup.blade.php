<!doctype html>
<html lang="pt-AO"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>Definir senha · Portal do Cliente</title><link rel="stylesheet" href="{{ asset('css/website/cliente-portal.css') }}"><script defer src="{{ asset('js/portal-password-setup.js') }}"></script></head>
<body><main class="password-setup"><a class="setup-brand" href="{{ route('cliente.portal.login') }}">LogiGate <span>Portal do Cliente</span></a><section class="panel setup-card">
@if($expired)
    <h1>Link indisponível</h1><p>Este link expirou, já foi utilizado ou foi substituído. Peça ao seu despachante um novo link de acesso.</p>
    <a class="button button-primary" href="{{ route('cliente.portal.login') }}">Voltar ao acesso</a>
@else
    <p class="eyebrow">O SEU ACESSO AO PORTAL</p><h1>Defina a sua senha</h1><p>Escolha uma senha pessoal. O link só pode ser utilizado uma vez.</p>
    @if($errors->any())<div class="notice notice-error" role="alert"><ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
    <p id="setup-link-error" class="notice notice-error" role="alert" hidden>Abra o link completo recebido na mensagem. Se o problema continuar, contacte o seu despachante.</p>
    <noscript><p class="notice notice-error">Active o JavaScript para utilizar este link de forma segura.</p></noscript>
    <form method="POST" action="{{ route('cliente.portal.password.setup.submit', $notificationId) }}" data-password-setup>@csrf
        <input type="hidden" name="token" value="{{ $submittedToken }}" autocomplete="off">
        <label for="new-password">Nova senha</label><input type="password" id="new-password" name="password" autocomplete="new-password" minlength="12" required aria-describedby="password-help"><small id="password-help">Pelo menos 12 caracteres, incluindo letras e números.</small>
        <label for="confirm-password">Confirmar senha</label><input type="password" id="confirm-password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
        <button class="button button-primary" type="submit">Guardar senha</button>
    </form>
@endif
</section></main></body></html>
