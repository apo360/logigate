# Documentação do Logigate

Índice revisto em 20/11/2026. Os relatórios descrevem o estado observado na sua data; não comprovam implantação nem validação actual. Propostas e análises não devem ser tratadas como funcionalidades entregues.

## Guias e plano de trabalho

| Documento | Finalidade |
| --- | --- |
| [Apresentação do projecto](../README.md) | Estrutura, preparação local e verificação. |
| [Plano de trabalho](../TODO.md) | Reorganização, Fase 3 de documentos e pendências. |
| [Arquitectura da interface](../LOGIGATE_UI_ARCHITECTURE.md) | Padrões de UI e caminho oficial de Processo. |
| [Mapa das camadas — 20/11/2026](mapa-camadas-2026-11-20.md) | Responsabilidades, entradas por módulo, sobreposições e sequência de consolidação. |
| [Inventário das camadas — 20/11/2026](inventario-camadas-2026-11-20.md) | 410 ficheiros PHP de Actions, Application, Domains e Services, com contagens de referências textuais. |
| [Instruções de desenvolvimento](../.github/instructions/Global%20Development%20Guidelines.instructions.md) | Arquitectura, isolamento, módulos protegidos e testes. |
| [Liberação da V1](liberacao-v1.md) | Sequência de homologação e critérios de produção; não aprova a release. |

## Operações — utilização e implementação documentada

- [Controlo de Custos e Tributos](processo-controlo-custos.md).
- [Exportação CRUD de petróleo bruto — 17/10/2026](exportacao-crude-2026-10-17.md).
- [Dashboards de Processos e Licenciamentos — 11–12/10/2026](dashboards-operacionais-2026-10-11.md).

## Navegação e compatibilidade

| Documento | Tipo |
| --- | --- |
| [Análise do menu lateral — 10/10/2026](analise-menu-lateral-2026-10-10.md) | Análise e recomendações. |
| [Papéis, módulos e menu dinâmico — 10/10/2026](avaliacao-menu-papeis-modulos-2026-10-10.md) | Avaliação do código e da base local. |
| [Protótipo do menu lateral](menu-lateral-proposta.html) | Proposta visual. |
| [Integração do menu — 10/10/2026](integracao-menu-implementada-2026-10-10.md) | Implementação local posterior à análise. |
| [Compatibilidade Laravel 12 / PHP 8.5 — 10/10/2026](compatibilidade-layout-laravel12-php85-2026-10-10.md) | Reparações e validação local do layout. |

## Website, pauta, marketplace e portal

Relatórios de alterações locais; consultar cada documento para o âmbito e a validação realizada.

- [Landing page — 05/10/2026](landing-page-2026-10-05.md) e [dinâmica visual](landing-motion-2026-10-05.md).
- [Estrutura partilhada do website — 06/10/2026](website-shell-2026-10-06.md).
- [Experiência do marketplace — 05/10/2026](marketplace-ux-2026-10-05.md).
- [Continuidade Pauta–Marketplace — 05/10/2026](pauta-marketplace-2026-10-05.md).
- [Consulta pública da pauta — 06/10/2026](pauta-consulta-2026-10-06.md) e [continuidade do desenho aprovado](consulta-pauta-continuidade-2026-10-06.md).
- [Front-end de acesso ao portal — 06/10/2026](portal-login-frontend-2026-10-06.md). Trata da interface de acesso; não substitui a validação de segurança e prontidão do portal.

## Auditorias, correcções e evidências históricas

| Documento | Leitura recomendada |
| --- | --- |
| [Auditoria do backend V1 — 01/10/2026](auditoria-backend-v1-2026-10-01.md) | Diagnóstico inicial; ler com correcções e testes posteriores. |
| [Correcções da auditoria V1](correcoes-auditoria-v1-2026-10-01.md) | Entregas por etapa, sem aprovação de produção. |
| [Resultados de testes V1 — 05/10/2026](resultados-testes-v1-2026-10-05.md) | Execuções seleccionadas num clone e limites da cobertura. |
| [Auditoria de Plano e Subscrição — 10/10/2026](auditoria-plano-subscricao-2026-10-10.md) | Histórico anterior às reparações. |
| [Correcções de Plano e Subscrição — 10/10/2026](correcoes-plano-subscricao-2026-10-10.md) | Relatório posterior à auditoria do submódulo. |
| [Análise de RelatorioController — 13/10/2026](analise-relatorio-controller-2026-10-13.md) | Diagnóstico do controller, não relatório de correcção. |
| [Análise completa de Jasper — 13/10/2026](analise-completa-relatorios-jasper-2026-10-13.md) | Complemento sobre serviços e templates. |

### Segurança e isolamento entre empresas

- [S1 — contexto de empresa activa](security/S1-active-tenant-context.md): relatório estrutural inicial.
- [S1.1 — validação em execução](security/S1.1-runtime-gate.md): evidência posterior ao gate pendente de S1.
- [S2 — RBAC por empresa](security/S2-company-scoped-rbac.md): implementação e validação de permissões por empresa.
- Inventários de apoio a S2: [legado](security/S2-legacy-inventory.json), [após alteração de schema](security/S2-post-schema-inventory.json) e [chamadores RBAC](security/S2-rbac-callers.txt).

Essas evidências têm âmbito e data próprios; não substituem a revisão completa de documentos/S3 prevista no TODO.

## Propostas para decisão

- [Planos e módulos — 10/10/2026](proposta-modulos-planos-2026-10-10.md).
- [Quota mensal de processos — 10/10/2026](proposta-quota-processos-2026-10-10.md).

Confirmar decisões e implementação no código antes de promover uma proposta a regra oficial.

## Manutenção

Manter guias de utilização e arquitectura separados dos relatórios datados. Ao acrescentar um relatório, indicar âmbito, ambiente, evidência e pendências; ligá-lo à análise anterior quando a actualizar. Preservar resultados históricos com a sua data e acrescentar novas validações sem apresentar execuções antigas como actuais.

Nesta primeira etapa, os ficheiros existentes mantêm os seus caminhos. A classificação de arquivos antigos, a consolidação das convenções e a reorganização de código continuam no [plano de trabalho](../TODO.md).
