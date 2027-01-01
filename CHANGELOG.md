# Changelog

Todas as mudanças relevantes do `ararahq/sdk` (PHP). Formato baseado em [Keep a Changelog](https://keepachangelog.com/pt-BR/1.1.0/), versionamento [SemVer](https://semver.org/lang/pt-BR/).

## [2.1.0] - 2026-12-31

### Permissões
- Só uma pessoa logada altera a recarga automática: a API recusa essa escrita a chaves de API (`403 DASHBOARD_ONLY`). Altere pelo painel. O método continua no SDK e a consulta não mudou.

### Adicionado
- `$sdk->media->upload()`, `messages->listByBatch()`, `messages->sendWithKeyTemplate()`.
- `sender` em `messages->sendBatch()` e `mediaUrl` em `conversations->reply()`.

### Corrigido
- `WebhookUtils::isInboundMessageEvent()` reconhece `message.received`.
- E-mail só com `html` deixou de ser recusado antes do envio.
- Erros no formato `{"error": "texto"}` trazem a mensagem da API em vez de `HTTP 400`.
- O retry não fica parado quando a API pede mais de 60 segundos, nem repete a recusa de frequência de marketing.
- `contacts->importBatch()` e `conversations->windowStatus()` mandam lista JSON mesmo quando o array tem índices soltos.
- Parâmetros de caminho (telefone, ids) vão codificados.

### Descontinuado
- `WebhookUtils::isRevenueRecoveryEvent()` e `isAbacatePayEvent()`: a API não envia esses eventos.

## [2.0.1] - 2026-11-15

### Alterado
- Descrição do pacote e README alinhados à descrição atual da AraraHQ. Sem mudança de código.

## [2.0.0] - 2026-09-24

### Breaking
- Removidos `$sdk->users`, `$sdk->organizations` e `$sdk->apiKeys`: nenhuma dessas rotas responde a API key (sempre 403). Para o usuário atual use `$sdk->auth()->me()` (`GET /auth/me`, exige chave ADMIN).
- `templates->get()`, `templates->delete()` recebem o `id` (UUID) do template, não o nome. Para achar pelo nome: `templates->list(name: 'welcome')`.
- `templates->list()` e `smartLinks->list()` devolvem `Arara\Pagination\PaginatedResponse` (`data` + `pagination`) em vez de array cru, e aceitam `page`/`size`.
- `messages->send()` aceita `whatsapp:+55...`, `+55...` ou só dígitos (quem valida é a API). A mídia vai como `mediaUrl`.
- Todo 403 vira `ForbiddenException` (antes era `AraraException` genérica): sem envelope ou vazio (chave sem permissão, recurso de outra organização) com `errorCode` nulo e a mensagem do corpo quando houver; com envelope, `errorCode` preenchido; `PLAN_FEATURE_LOCKED` vira a subclasse `PlanFeatureLockedException`. 401 continua `AuthenticationException`. 5xx (502, 503...) vira `InternalServerException` com o status real.
- Retry automático nunca repete POST/PATCH sem `Idempotency-Key`.

### Adicionado
- `Idempotency-Key` automático (UUID v4) em `messages->send()`, `messages->sendBatch()` e `campaigns->create()`, reaproveitado em todos os retries da mesma chamada. O caller pode passar a própria chave.
- `PlanFeatureLockedException` (403 `PLAN_FEATURE_LOCKED`) com `feature`, `currentPlan`, `upgradeTo`; `ForbiddenException` para os demais 403.
- `AraraException` expõe `details` e `retryAfter`.
- `messages->get($id)`, `messages->sendBatch($templateName, $messages)` (até 1000).
- `templates->getStatus($id)`, `templates->analytics($id = null, $period = '30d')`.
- `$sdk->optOuts` (`list`, `add`, `get`, `remove`).
- Workflow de release: a cada push na `main`, se `Arara::VERSION` ainda não tem tag, cria tag e GitHub release (Packagist atualiza pelo webhook).

## [1.8.1]
- Versão anterior publicada no Packagist.
