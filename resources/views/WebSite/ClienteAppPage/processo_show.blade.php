@extends('WebSite.ClienteAppPage.layout')
@section('title', 'Detalhe do processo')
@section('content')
<a class="back-link" href="{{ route('cliente.portal.processos.index') }}">← Voltar aos meus processos</a>
<div class="page-heading"><div><p class="eyebrow">DETALHE DO PROCESSO</p><h1>{{ $processo->NrProcesso ?: 'Processo #'.$processo->id }}</h1><p>{{ $processo->Descricao ?: 'Acompanhe a informação partilhada sobre este processo.' }}</p></div>@include('WebSite.ClienteAppPage.partials.estado', ['estado' => $processo->Estado])</div>
<section class="panel process-overview"><div class="panel-heading"><div><h2>Informação do processo</h2><p>Actualizado em {{ $processo->updated_at?->format('d/m/Y H:i') ?? 'data não indicada' }}.</p></div></div>
<dl class="detail-grid">@foreach(['RefCliente' => 'Referência do cliente', 'NrDU' => 'Declaração Única (DU)', 'BLC_Porte' => 'BL / Carta de Porte', 'registo_transporte' => 'Identificação do transporte'] as $field => $label)<div><dt>{{ $label }}</dt><dd>{{ filled($processo->$field) ? $processo->$field : 'Não indicado' }}</dd></div>@endforeach</dl>
<div class="process-dates">@foreach(['DataAbertura' => 'Abertura', 'DataChegada' => 'Chegada prevista', 'DataFecho' => 'Fecho'] as $field => $label)<div><span class="date-dot" aria-hidden="true"></span><div><span>{{ $label }}</span><strong>{{ $processo->$field ? \Illuminate\Support\Carbon::parse($processo->$field)->format('d/m/Y') : 'Não indicada' }}</strong></div></div>@endforeach</div></section>
<section class="panel"><div class="panel-heading"><div><p class="eyebrow">FICHEIROS PARTILHADOS</p><h2>Documentos do processo <span class="heading-count">{{ $documentos->total() }}</span></h2><p>Documentos deste processo disponibilizados para o seu acesso.</p></div></div>@include('WebSite.ClienteAppPage.partials.documentos-list')@include('WebSite.ClienteAppPage.partials.pagination', ['paginator' => $documentos, 'label' => 'documentos'])</section>
<p class="support-note">Precisa de esclarecer alguma informação? Contacte a empresa que acompanha este processo e indique o número acima.</p>
@endsection
