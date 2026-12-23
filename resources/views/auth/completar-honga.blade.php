<x-access-layout title="Completar o registo" :step="2" :wide="true">
    <div class="provider-brand"><img src="{{ asset('images/brands/honga-yetu.webp') }}" alt="Honga Yetu" width="122" height="77"><span>CONTA LIGADA<br>À HONGA YETU</span></div>
    <span class="eyebrow">MAIS UM PASSO</span><h1>Vamos conhecer a sua empresa.</h1>
    <p class="intro">Olá, {{ auth()->user()->name }}. Complete os dados para preparar a sua empresa no Logigate.</p>
    <div class="signed-account"><span class="account-avatar" aria-hidden="true">{{ mb_substr(auth()->user()->name, 0, 1) }}</span><div><strong>{{ auth()->user()->name }}</strong><small>{{ auth()->user()->email }}</small></div><span class="status-dot" aria-label="Conta ligada"></span></div>
    <x-validation-errors role="alert" />
    <form action="{{ route('honga.registo.store') }}" method="post" class="account-form">@csrf
        <div class="form-grid">
            <label class="field field--full">Nome da empresa<input name="empresa" value="{{ old('empresa') }}" required maxlength="255" autocomplete="organization" placeholder="Nome comercial da empresa"></label>
            <label class="field field--full">NIF<input name="nif" value="{{ old('nif') }}" required maxlength="20" pattern="([0-9]{10}|[0-9]{9}[a-zA-Z]{2}[0-9]{3})" placeholder="NIF da empresa"><small>Indique o NIF ou o número de identificação aceite para o registo.</small></label>
            <label class="field field--full">Endereço<input name="endereco" value="{{ old('endereco') }}" required maxlength="255" autocomplete="street-address" placeholder="Rua, bairro e localidade"></label>
        </div>
        @if(config('honga.services_url'))
            <p class="field-heading">DADOS PARA A LIGAÇÃO AO LOGIGATE</p>
            @if($centralError)<p role="alert" class="notice notice--error">{{ $centralError }}</p>@endif
            @include('integracoes.dados-ligacao')
        @endif
        <button class="primary-button" type="submit">Criar empresa e continuar <span aria-hidden="true">→</span></button>
        <p class="form-caption">Se o NIF já estiver no Logigate, será enviado um pedido de ligação.</p>
    </form>
</x-access-layout>
