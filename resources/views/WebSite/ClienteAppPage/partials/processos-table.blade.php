@if($processos->isNotEmpty())
<div class="table-scroll" role="region" aria-label="Processos do cliente" tabindex="0">
<table class="portal-table"><thead><tr><th scope="col">Processo / Referência</th><th scope="col">Descrição</th><th scope="col">Estado</th><th scope="col">Abertura</th><th scope="col"><span class="sr-only">Acção</span></th></tr></thead>
<tbody>@foreach($processos as $processo)
    <tr><td><a class="process-number" href="{{ route('cliente.portal.processos.show', $processo->id) }}">{{ $processo->NrProcesso ?: 'Processo #'.$processo->id }}</a><small>{{ $processo->RefCliente ?: 'Sem referência do cliente' }}</small></td>
        <td class="description-cell">{{ $processo->Descricao ?: 'Descrição não indicada' }}</td>
        <td>@include('WebSite.ClienteAppPage.partials.estado', ['estado' => $processo->Estado])</td>
        <td class="nowrap">{{ $processo->DataAbertura ? \Illuminate\Support\Carbon::parse($processo->DataAbertura)->format('d/m/Y') : '—' }}</td>
        <td><a class="table-action" href="{{ route('cliente.portal.processos.show', $processo->id) }}" aria-label="Ver processo {{ $processo->NrProcesso ?: $processo->id }}">Ver @include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'arrow'])</a></td></tr>
@endforeach</tbody></table></div>
@else
<div class="empty-state">@include('WebSite.ClienteAppPage.partials.icon', ['icon' => 'box'])<h3>{{ $emptyTitle ?? 'Ainda não tem processos' }}</h3><p>{{ $emptyDescription ?? 'Os processos associados ao seu acesso aparecerão aqui.' }}</p></div>
@endif
