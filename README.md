# Logigate

ERP aduaneiro e plataforma SaaS para gestão de clientes, processos, licenciamentos, mercadorias e documentos, com portal do cliente, pauta e marketplace.

## Documentação

- [Índice da documentação](docs/README.md): guias, implementações, auditorias e propostas.
- [Plano de trabalho](TODO.md): reorganização e revisão da Fase 3 de documentos.
- [Arquitectura da interface](LOGIGATE_UI_ARCHITECTURE.md): padrões e caminho oficial de Processo.
- [Preparação da V1](docs/liberacao-v1.md): critérios e pendências de homologação.
- [Instruções de desenvolvimento](.github/instructions/Global%20Development%20Guidelines.instructions.md): regras do projecto.

## Tecnologias

Os manifestos declaram PHP `^8.2`, Laravel `^12.0`, Livewire `^3.0`, Jetstream, Sanctum, Spatie Permission e armazenamento S3. O projecto usa MySQL/MariaDB, Blade, Tailwind CSS, Alpine.js, Vite e PHPUnit.

Consultar `composer.lock` e `package-lock.json` para versões fixadas e o ambiente instalado para versões efectivamente disponíveis. Relatórios datados podem descrever versões anteriores.

## Estrutura

| Caminho | Conteúdo |
| --- | --- |
| `app/Application/` | Casos de uso, actions, DTOs e serviços de aplicação por módulo. |
| `app/Domains/` | Código de domínio, enums, regras e value objects. |
| `app/Infrastructure/` | Implementações de infraestrutura e integrações. |
| `app/Http/`, `app/Livewire/`, `app/Models/` | Controllers, componentes e modelos Eloquent. |
| `app/Actions/`, `app/Services/` | Actions e serviços existentes; confirmar o caminho oficial de cada módulo antes de acrescentar código. |
| `resources/`, `public/`, `routes/` | Views, fontes da interface, ficheiros públicos e rotas. |
| `database/` | Migrations, factories e seeders. |
| `tests/` | Testes e runners com preparação específica de ambiente. |
| `docs/` | Documentação técnica, relatórios e propostas. |
| `reports/` | Templates e artefactos Jasper. |
| `scripts/`, `tools/` | Auditorias, previews, verificações e utilitários; rever antes de executar. |

As pastas `backup_antigo/`, `html/`, `latex/` e `ocean_system/` aguardam inventário de utilização. A sua presença não significa que possam ser removidas. A reorganização será incremental, preservando rotas e compatibilidade.

## Preparação local

1. Disponibilizar PHP compatível, Composer, Node.js/npm e MySQL/MariaDB. Confirmar as extensões exigidas pelo Composer.
2. Preparar um `.env` local com configuração própria do ambiente. Este checkout não inclui `.env.example`; os scripts padrão de criação do Laravel não fornecem aqui um exemplo válido. Não versionar credenciais.
3. Rever os scripts de instalação do Composer e instalar dependências com `composer install` e `npm ci`. O Composer executa a descoberta de packages.
4. Num ambiente novo, gerar a chave com `php artisan key:generate`. Preservar a chave de ambientes existentes.
5. Rever o schema e as migrations necessárias antes de aplicar alterações ao banco; instalar dependências não prepara os dados de negócio.
6. Iniciar o servidor local com `php artisan serve` e os assets com `npm run dev`. Para gerar assets de distribuição, usar `npm run build`.

Filas, storage e integrações exigem configuração própria. Consultar a sequência de homologação no plano da V1.

## Verificação

Antes de executar testes, rever os ficheiros escolhidos e confirmar uma base de testes isolada. `tests/run-isolated.php` exige `.env` com `APP_ENV=testing` e `DB_DATABASE=logigate_testing`; carrega as credenciais apenas no processo. O runner valida o ambiente, mas não garante que um teste seja não destrutivo.

Exemplo, depois de rever o teste e preparar o ambiente:

```powershell
php tests/run-isolated.php tests/Unit/ActiveTenantContextTest.php
```

O modo `--v1-sandbox` depende de um clone já preparado e de `tests/.v1-sandbox.json` válido. Outros runners têm pré-condições próprias. Os [resultados de 05/10/2026](docs/resultados-testes-v1-2026-10-05.md) são históricos e não constituem uma execução actual.

## Manutenção

- Limitar dados de negócio à empresa activa e manter as verificações de autorização.
- Seguir `app/Application/Processo/` para novos fluxos de Processo, conforme o guia de UI.
- Refactorizar um módulo de cada vez, com testes relevantes e preservação das alterações locais existentes.
- Rever as restrições dos módulos protegidos nas instruções de desenvolvimento antes de os alterar.
- Actualizar documentação com evidência, distinguindo código existente, validação executada e prontidão de produção.
