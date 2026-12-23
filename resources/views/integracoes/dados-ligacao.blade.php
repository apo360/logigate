<div class="form-grid">
    <label class="field">Telefone da empresa<input name="telefone" value="{{ old('telefone', $empresa->Contacto_movel ?? '') }}" required pattern="[29][0-9]{8}" maxlength="9" inputmode="tel" autocomplete="tel-national" placeholder="9XXXXXXXX"><small>9 algarismos, sem o indicativo +244.</small></label>
    <label class="field">Sector de actividade<input name="sector_actuacao" value="{{ old('sector_actuacao', $empresa->ActividadeComercial ?? '') }}" required maxlength="255" placeholder="Ex.: despacho aduaneiro"></label>
    @foreach(['categoria_id' => ['Categoria', 'categorias'], 'provincia_id' => ['Província', 'provincias']] as $field => [$label, $list])
    <label class="field">{{ $label }}<select name="{{ $field }}" required><option value="">Escolher {{ mb_strtolower($label) }}</option>
        @foreach($catalogue[$list] ?? [] as $item)<option value="{{ $item['id'] }}" @selected((string)old($field) === (string)$item['id'])>{{ $item['nome'] }}</option>@endforeach
    </select></label>
    @endforeach
</div>
