<!doctype html>
<html lang="pt-AO"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer"><title>Validar acesso · Portal do Cliente</title><link rel="stylesheet" href="{{ asset('css/website/cliente-portal.css') }}"></head>
<body><main class="password-setup"><a class="setup-brand" href="{{ route('cliente.portal.login') }}">LogiGate <span>Portal do Cliente</span></a><section class="panel setup-card">
    <p class="eyebrow">O SEU ACESSO AO PORTAL</p>
    @if($messages)<div class="notice notice-error" role="alert"><ul>@foreach($messages as $message)<li>{{ $message }}</li>@endforeach</ul></div>@endif
    @if($step === 'code')
        <h1>Validar código WhatsApp</h1>
        <p>Indique o utilizador fornecido pelo seu despachante e o código de oito dígitos recebido por WhatsApp. Depois poderá definir a sua senha.</p>
        <p>O código é temporário e só pode ser validado uma vez. Se expirou ou não chegou, contacte o seu despachante.</p>
        <form method="POST" action="{{ route('cliente.portal.otp.verify') }}">@csrf
            <label for="portal-username">Utilizador</label><input id="portal-username" name="username" autocomplete="username" maxlength="255" required>
            <label for="portal-code">Código WhatsApp</label><input id="portal-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}" minlength="8" maxlength="8" required>
            <button class="button button-primary" type="submit">Validar código</button>
        </form>
    @else
        <h1>Defina a sua senha</h1>
        @if($username)<p>Utilizador: <strong>{{ $username }}</strong></p>@endif
        <p>Código validado. Tem 10 minutos para guardar a sua senha nesta sessão.</p>
        <form method="POST" action="{{ route('cliente.portal.otp.password') }}">@csrf
            <label for="new-password">Nova senha</label><input type="password" id="new-password" name="password" autocomplete="new-password" minlength="12" required aria-describedby="password-help"><small id="password-help">Pelo menos 12 caracteres, incluindo letras e números.</small>
            <label for="confirm-password">Confirmar senha</label><input type="password" id="confirm-password" name="password_confirmation" autocomplete="new-password" minlength="12" required>
            <button class="button button-primary" type="submit">Guardar senha</button>
        </form>
    @endif
    <p><a href="{{ route('cliente.portal.login') }}">Voltar ao acesso</a></p>
</section></main></body></html>
