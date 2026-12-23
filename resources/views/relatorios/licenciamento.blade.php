<x-app-layout>
<div class="container">
    <h2>Relatório: {{ ucfirst($tipo) }}</h2>

    @if($relatorio->isEmpty())
        <p>Não existem licenciamentos no período seleccionado.</p>
    @else
    <table class="table table-bordered">
        <thead>
            <tr>
                @foreach ($relatorio->first()->toArray() as $key => $value)
                    <th>{{ ucfirst(str_replace('_', ' ', $key)) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($relatorio as $item)
                <tr>
                    @foreach ($item->toArray() as $value)
                        <td>{{ $value }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
    @endif
</div>
</x-app-layout>