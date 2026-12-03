@extends('WebSite.ClienteAppPage.layout')
@section('title', 'Documentos')
@section('content')
<div class="page-heading"><div><p class="eyebrow">O SEU ARQUIVO</p><h1>Documentos</h1><p>Consulte os ficheiros partilhados consigo ou envie um documento à sua empresa.</p></div><span class="count-pill">{{ $documentos->total() }} {{ $documentos->total() === 1 ? 'documento' : 'documentos' }}</span></div>
<section class="panel"><div class="panel-heading"><div><h2>Documentos partilhados</h2><p>Documentos do cliente e dos processos associados ao seu acesso.</p></div></div>@include('WebSite.ClienteAppPage.partials.documentos-list', ['showProcessLink' => true])@include('WebSite.ClienteAppPage.partials.pagination', ['paginator' => $documentos, 'label' => 'documentos'])</section>
<section class="panel upload-panel"><div class="panel-heading"><div><h2>Enviar documento</h2><p>O ficheiro será enviado para a sua ficha de cliente para análise da empresa.</p></div></div>
    @if($errors->any())<div class="notice notice-error" role="alert"><strong>Verifique os campos indicados.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    <form class="upload-form" method="POST" action="{{ route('cliente.portal.documentos.upload') }}" enctype="multipart/form-data">@csrf
        <div><label for="documento">Ficheiro</label><input type="file" id="documento" name="documento" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx" required aria-describedby="file-help"><small class="field-help" id="file-help">PDF, JPG, PNG, Word ou Excel · Máximo 10 MB.</small></div>
        <div><label for="categoria">Categoria</label><select id="categoria" name="categoria">@foreach(['documentos' => 'Geral', 'documentos_identificacao' => 'Identificação', 'contratos' => 'Procuração / Contrato', 'comprovativos' => 'Comprovativo', 'recibos' => 'Documento fiscal', 'outros' => 'Outro'] as $value => $label)<option value="{{ $value }}" @selected(old('categoria', 'documentos') === $value)>{{ $label }}</option>@endforeach</select></div>
        <div class="upload-observation"><label for="observacao">Observação <span class="optional">(opcional)</span></label><textarea id="observacao" name="observacao" rows="3" maxlength="500">{{ old('observacao') }}</textarea></div>
        <div class="upload-observation"><button class="button button-primary" type="submit">Enviar documento @include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'arrow'])</button></div>
    </form>
</section>
@endsection
