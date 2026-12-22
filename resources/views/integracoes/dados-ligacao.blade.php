<label class="block">Telefone da empresa<input name="telefone" value="{{ old('telefone', $empresa->Contacto_movel ?? '') }}" required pattern="[29][0-9]{8}" maxlength="9" class="mt-1 block w-full rounded border-gray-300"></label>
<label class="block">Sector de actividade<input name="sector_actuacao" value="{{ old('sector_actuacao', $empresa->ActividadeComercial ?? '') }}" required maxlength="255" class="mt-1 block w-full rounded border-gray-300"></label>
@foreach(['categoria_id' => ['Categoria', 'categorias'], 'provincia_id' => ['Província', 'provincias']] as $field => [$label, $list])
<label class="block">{{ $label }}<select name="{{ $field }}" required class="mt-1 block w-full rounded border-gray-300"><option value="">Escolher</option>
@foreach($catalogue[$list] ?? [] as $item)<option value="{{ $item['id'] }}" @selected((string)old($field) === (string)$item['id'])>{{ $item['nome'] }}</option>@endforeach
</select></label>
@endforeach
