<x-access-layout title="Seleccionar empresa" :step="2">
    @if(auth()->user()->honga_user_id)<div class="provider-brand"><img src="{{ asset('images/brands/honga-yetu.webp') }}" alt="Honga Yetu" width="122" height="77"><span>UMA CONTA<br>AS SUAS EMPRESAS</span></div>@endif
    <span class="eyebrow">O SEU ESPAÇO DE TRABALHO</span><h1>Com que empresa vamos trabalhar?</h1>
    <p class="intro">Escolha a empresa a que pretende aceder. Os processos e os documentos apresentados serão os dessa empresa.</p>
    <div class="signed-account"><span class="account-avatar" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small></div><span class="status-dot" aria-hidden="true"></span></div>
    <x-validation-errors role="alert" />
    @if($empresas->isEmpty())
        <p class="notice" role="status">Ainda não tem acesso a nenhuma empresa. Contacte o administrador da empresa para obter acesso.</p>
    @else
    <form method="post" action="{{ route('empresa-context.update') }}" class="account-form">@csrf
        <label class="field" for="empresa_id">Empresa<select id="empresa_id" name="empresa_id" required><option value="">Seleccione uma empresa</option>
            @foreach($empresas as $empresa)<option value="{{ $empresa->id }}" @selected((int)old('empresa_id', $activeEmpresaId) === (int)$empresa->id)>{{ $empresa->Empresa }}</option>@endforeach
        </select></label>
        <button class="primary-button" type="submit">Continuar para a empresa <span aria-hidden="true">→</span></button>
    </form>
    @endif
</x-access-layout>
