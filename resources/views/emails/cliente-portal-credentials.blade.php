<!doctype html><html lang="pt-AO"><head><meta charset="utf-8"><title>Acesso ao Portal do Cliente</title></head>
<body style="font-family:Arial,sans-serif;color:#172c43;line-height:1.7;padding:24px;max-width:600px;margin:auto">
<h1 style="font-size:23px;color:#061f40">O seu acesso ao Portal do Cliente</h1>
<p>A empresa {{ $companyName }} disponibilizou o seu acesso ao portal.</p>
<div style="padding:20px;background:#f0f5fa;border-radius:8px"><p><strong>Utilizador:</strong> {{ $username }}</p></div>
<p><a href="{{ $activationUrl }}" style="color:#155b91;font-weight:bold">Definir a minha senha</a></p>
@if($usesOtp)<p>Na página, indique o seu utilizador e o código de oito dígitos enviado separadamente por WhatsApp. Depois de validar o código, defina a sua senha. O código é temporário e só pode ser validado uma vez.</p>@else<p>O link é temporário e só pode ser utilizado uma vez.</p>@endif
<p>Não partilhe esta mensagem. Se não reconhece este envio, contacte a empresa que acompanha a sua operação.</p><p>LogiGate · Portal do Cliente</p>
</body></html>
