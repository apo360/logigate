@php
    $label = trim((string) $estado) ?: 'Sem estado';
    $tone = match(mb_strtolower($label)) {
        'concluído', 'concluido', 'fechado', 'finalizado' => 'success',
        'suspenso', 'cancelado', 'anulado' => 'muted',
        'pendente', 'em processamento', 'em curso' => 'warning',
        default => 'info',
    };
@endphp
<span class="status-badge status-{{ $tone }}"><span aria-hidden="true"></span>{{ $label }}</span>
