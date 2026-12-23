{{-- Modal de Credenciais do Cliente Portal --}}
{{-- resources/views/livewire/customers/portal-credencia-modal.blade.php --}}
<div>
    @if($open)
        <div class="fixed inset-0 z-50 overflow-y-auto" wire:key="portal-credentials-modal" @if($pollDelivery) wire:poll.5s="refreshDelivery" @endif>
            <div class="flex min-h-screen items-center justify-center p-4">
                <div class="fixed inset-0 bg-gray-900/60"
                     wire:click="closeModal"></div>

                <div class="relative w-full max-w-xl rounded-xl bg-white p-6 shadow-xl" role="dialog" aria-modal="true" aria-labelledby="portal-credentials-title" x-data="{ copyFeedback: '' }" x-on:keydown.escape.window="$wire.closeModal()">
                    <div class="mb-5 flex items-start justify-between">
                        <div>
                            <h2 id="portal-credentials-title" class="text-lg font-bold text-gray-900">
                                Credenciais do Cliente Portal
                            </h2>

                            <p class="mt-1 text-sm text-gray-500">
                                {{ $customer?->CompanyName }}
                            </p>
                        </div>

                        <button type="button"
                                wire:click="closeModal"
                                aria-label="Fechar credenciais do portal"
                                class="rounded-lg px-2 py-1 text-gray-500 hover:bg-gray-100">
                            ✕
                        </button>
                    </div>

                    <div class="rounded-lg bg-blue-50 p-4 text-sm text-blue-800">
                        As credenciais permitem que o cliente aceda ao Portal do Cliente para consultar processos,
                        licenciamentos e documentos autorizados.
                    </div>

                    <div class="mt-5 flex flex-col gap-3 sm:flex-row">
                        <button type="button"
                                wire:click="createCredentials"
                                wire:loading.attr="disabled"
                                wire:target="createCredentials,resetCredentials,sendEmail,sendWhatsapp"
                                class="flex-1 rounded-lg bg-blue-600 px-4 py-3 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                            <span wire:loading.remove wire:target="createCredentials">
                                Criar Credenciais
                            </span>
                            <span wire:loading wire:target="createCredentials">
                                A criar...
                            </span>
                        </button>

                        <button type="button"
                                wire:click="resetCredentials"
                                wire:loading.attr="disabled"
                                wire:target="createCredentials,resetCredentials,sendEmail,sendWhatsapp"
                                class="flex-1 rounded-lg bg-amber-600 px-4 py-3 text-sm font-semibold text-white hover:bg-amber-700 disabled:opacity-50">
                            <span wire:loading.remove wire:target="resetCredentials">
                                Redefinir Password
                            </span>
                            <span wire:loading wire:target="resetCredentials">
                                A redefinir...
                            </span>
                        </button>
                    </div>

                    @if($credentials)
                        <div class="mt-5 rounded-lg border border-green-200 bg-green-50 p-4 text-sm">
                            <h3 class="mb-2 font-semibold text-green-800">
                                Resultado
                            </h3>

                            <div class="space-y-1 text-green-900">
                                <div>
                                    <strong>Utilizador:</strong>
                                    {{ $credentials['username'] ?? 'Não informado' }}
                                </div>

                                @if($activationUrl)<p class="pt-2">{{ $usesOtp ? 'O importador valida o código recebido por WhatsApp e define a senha no portal. Copie ou envie por email o utilizador e o endereço de acesso. O código não é apresentado ao despachante.' : 'O importador define a sua própria senha através de um link temporário de uso único.' }} Nenhuma senha é enviada na mensagem.</p>@endif

                                @if(!empty($credentials['message']))
                                    <div class="pt-2 text-green-700">
                                        {{ $credentials['message'] }}
                                    </div>
                                @endif
                            </div>
                        </div>
                    @endif

                    <textarea x-ref="credentialsText" wire:key="portal-copy-{{ hash('sha256', $credentialsText) }}" class="sr-only" readonly tabindex="-1" aria-label="Credenciais para copiar">{{ $credentialsText }}</textarea>
                    <p class="mt-3 text-sm text-gray-600" role="status" x-text="copyFeedback"></p>
                    @if($deliveryMessage)<p class="mt-3 rounded-lg bg-blue-50 p-3 text-sm text-blue-900" role="status">{{ $deliveryMessage }}</p>@endif
                    @if($whatsappStatusMessage)<p @class(['mt-3 rounded-lg border p-3 text-sm', 'border-red-200 bg-red-50 text-red-900' => $deliveryFailed, 'border-blue-200 bg-blue-50 text-blue-900' => !$deliveryFailed]) role="{{ $deliveryFailed ? 'alert' : 'status' }}">{{ $whatsappStatusMessage }}</p>@endif
                    @if($whatsappMessageId)<p class="mt-2 break-all text-xs text-gray-500">Referência do envio WhatsApp: {{ $whatsappMessageId }}</p>@endif
                    <div class="mt-4 space-y-1 text-xs text-gray-500">
                        <p>Email: {{ $customer?->Email ?: 'Não indicado na ficha do cliente' }}</p>
                        <p>WhatsApp: {{ $customer?->Telephone ?: 'Telefone não indicado' }}</p>
                        @if(!$emailAvailable)<p>Adicione um email válido na ficha do cliente para activar o envio por email.</p>@endif
                        @if(!$phoneAvailable)<p>Adicione um telefone válido com indicativo internacional (ou um número angolano de 9 dígitos).</p>@endif
                        @if(!$credentials)<p>Crie as credenciais para iniciar a comunicação automática.</p>@endif
                    </div>
                    <div class="mt-6 flex flex-wrap items-start justify-between gap-3">

                        {{-- Botões a esquerda de copiar, enviar por email, enviar por whatsapp --}}
                        <div class="flex flex-wrap gap-2">
                            <button type="button"
                                    x-on:click="copyFeedback = ''; try { if (navigator.clipboard &amp;&amp; window.isSecureContext) { await navigator.clipboard.writeText($refs.credentialsText.value); } else { $refs.credentialsText.focus(); $refs.credentialsText.select(); if (!document.execCommand('copy')) throw new Error(); } copyFeedback = 'Credenciais copiadas.'; } catch (error) { copyFeedback = 'Não foi possível copiar automaticamente. Seleccione e copie as credenciais apresentadas.'; }"
                                    wire:loading.attr="disabled" wire:target="createCredentials,resetCredentials"
                                    @disabled(!$hasCredentials)
                                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50">
                                Copiar
                            </button>

                            <button type="button"
                                    wire:click="sendEmail"
                                    wire:loading.attr="disabled" wire:target="createCredentials,resetCredentials,sendEmail,sendWhatsapp"
                                    @disabled(!$hasCredentials || !$emailAvailable || $emailSent)
                                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50">
                                <span wire:loading.remove wire:target="sendEmail">{{ $emailSent ? 'Email enviado' : 'Enviar por Email' }}</span>
                                <span wire:loading wire:target="sendEmail">A enviar...</span>
                            </button>

                            <button type="button"
                                    wire:click="sendWhatsapp"
                                    wire:loading.attr="disabled" wire:target="createCredentials,resetCredentials,sendEmail,sendWhatsapp"
                                    @disabled(!$canRetryWhatsapp)
                                    class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-50">
                                <span wire:loading.remove wire:target="sendWhatsapp">{{ $whatsappSent ? 'WhatsApp aceite' : 'Repetir envio WhatsApp' }}</span>
                                <span wire:loading wire:target="sendWhatsapp">A enviar...</span>
                            </button>
                        </div>

                        {{-- Botão de Fechar a direita --}}
                        <button type="button"
                                wire:click="closeModal"
                                class="ml-auto rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                            Fechar
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>
