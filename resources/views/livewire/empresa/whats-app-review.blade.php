<section class="rounded-lg border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900" aria-labelledby="whatsapp-review-title">
    <h2 id="whatsapp-review-title" class="text-xl font-bold">WhatsApp — Modelos e demonstração</h2>
    <p class="mt-2 text-sm">A conta e as credenciais pertencem à empresa activa. As chamadas são feitas pelo servidor. A aprovação dos modelos é decidida pela Meta.</p>
    <div class="mt-4 flex flex-wrap gap-3">
        <button type="button" wire:click="inspectSender" wire:loading.attr="disabled" class="rounded-lg border px-4 py-2">Verificar remetente</button>
        <button type="button" wire:click="validatePortalTemplate" wire:loading.attr="disabled" class="rounded-lg border px-4 py-2">Validar modelo do portal</button>
    </div>
    @if($sender)
        <dl class="mt-3 rounded-lg bg-slate-100 p-3 text-sm dark:bg-slate-800">
            <div>WABA: {{ $sender['waba_id'] }} · Phone Number ID: {{ $sender['phone_number_id'] }}</div>
            <div>Remetente: •••• {{ $sender['sender_last_four'] }} · {{ $sender['verified_name'] }}</div>
            <div>Plataforma: {{ $sender['platform_type'] ?: 'não informada' }} · Verificação: {{ $sender['code_verification_status'] ?: 'não informada' }}</div>
            <div>Apps subscritos: {{ implode(', ', $sender['subscribed_app_ids']) ?: 'nenhum devolvido' }}</div>
        </dl>
    @endif
    @if($feedback)<p role="status" class="mt-4 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-950">{{ $feedback }}</p>@endif
    <form wire:submit="createTemplate" class="mt-6 space-y-3">
        <h3 class="font-semibold">Criar modelo na Meta</h3>
        <p class="text-sm">Categoria: AUTHENTICATION. Texto predefinido pela Meta, com recomendação de segurança e botão Copiar código. O único parâmetro no envio será um código de verificação; este modelo não aceita links.</p>
        <p class="text-sm">Depois da aprovação, configure este nome e idioma na integração e clique em Validar modelo do portal. O importador recebe o código por WhatsApp e usa a página Validar código para definir a senha. Criar o modelo não envia mensagens.</p>
        <div class="grid gap-3 sm:grid-cols-2">
            <label>Nome do modelo<input wire:model="name" required pattern="[a-z0-9_]+" maxlength="512" class="mt-1 w-full rounded-lg border-slate-300" /></label>
            <label>Idioma<select wire:model="language" class="mt-1 w-full rounded-lg border-slate-300"><option value="pt_PT">Português (Portugal) — pt_PT</option><option value="pt_BR">Português (Brasil) — pt_BR</option></select></label>
        </div>
        @error('name')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
        @error('language')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
        <p class="text-sm">Pré-visualização ilustrativa; o texto e o botão são traduzidos pela Meta para o idioma seleccionado.</p>
        <blockquote class="rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800">{{ $bodyExample }}<span class="mt-2 block">[Copiar código]</span></blockquote>
        <button type="submit" wire:loading.attr="disabled" wire:confirm="Criar este modelo na conta Meta da empresa activa?" class="rounded-lg bg-blue-700 px-4 py-2 font-semibold text-white">Criar modelo</button>
    </form>
    @if($created)<p class="mt-3 text-sm">Resultado POST: {{ $created['name'] }} · {{ $created['language'] }} · <strong>{{ $created['status'] }}</strong> · Categoria {{ $created['category'] }} · ID {{ $created['id'] }}</p>@endif
    <form wire:submit="listTemplates" class="mt-6 flex flex-wrap items-end gap-3">
        <label>Filtrar pelo nome<input wire:model="filter" placeholder="Vazio: primeiros 100 modelos" class="mt-1 block rounded-lg border-slate-300" /></label>
        <button type="submit" wire:loading.attr="disabled" class="rounded-lg border px-4 py-2">Consultar modelos (GET)</button>
    </form>
    @error('filter')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
    <div class="mt-3 overflow-x-auto"><table class="w-full text-left text-sm"><thead><tr><th class="p-2">Nome</th><th>Idioma</th><th>Estado Meta</th><th>Categoria</th><th>Motivo da rejeição</th></tr></thead><tbody>
        @forelse($templates as $template)<tr wire:key="meta-template-{{ $template['id'] }}-{{ $template['language'] }}" class="border-t"><td class="p-2">{{ $template['name'] }}</td><td>{{ $template['language'] }}</td><td>{{ $template['status'] }}</td><td>{{ $template['category'] }}</td><td>{{ $template['status'] === 'REJECTED' ? ($template['rejected_reason'] ?? 'Não informado') : '—' }}</td></tr>
        @empty<tr><td colspan="5" class="p-2">Nenhum modelo carregado. Use Consultar modelos.</td></tr>@endforelse
    </tbody></table></div>
    @if($more)<p class="text-sm">Existem mais modelos. Filtre pelo nome exacto para confirmar o modelo pretendido.</p>@endif
    <details class="mt-6 rounded-lg border p-4">
        <summary class="cursor-pointer font-semibold">Teste do canal — hello_world / en_US</summary>
        <p class="mt-2 text-sm">Envia apenas o modelo de teste aprovado. Não envia credenciais nem link e não substitui a demonstração do portal. Disponível apenas numa ligação activa de teste; confirme na Meta que o destinatário está verificado e autorizado.</p>
        <form wire:submit="sendChannelTest" class="mt-3 space-y-3">
            <label class="block">Número de teste autorizado<input type="tel" wire:model="recipient" autocomplete="off" class="mt-1 block w-full rounded-lg border-slate-300" @disabled($sendAttempted) /></label>
            <label class="flex items-start gap-2"><input type="checkbox" wire:model="verifiedRecipient" class="mt-1" @disabled($sendAttempted) /><span>Confirmei este destinatário na lista verificada da Meta e tenho autorização para este ensaio.</span></label>
            @error('recipient')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
            @error('verifiedRecipient')<p class="text-sm text-red-700">Confirme a verificação e autorização do destinatário.</p>@enderror
            <button type="submit" wire:loading.attr="disabled" @disabled($sendAttempted) class="rounded-lg bg-green-700 px-4 py-2 font-semibold text-white disabled:opacity-50">Enviar teste do canal</button>
        </form>
        @if($messageId)<p class="mt-3 break-all text-sm">Aceite pela Meta · wamid: {{ $messageId }}. Confirme a mesma mensagem no WhatsApp; este estado não comprova entrega.</p>@endif
    </details>
</section>
