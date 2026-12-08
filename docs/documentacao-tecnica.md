# Documentação Técnica — SaaS de Gestão de Clínicas

## 1. Visão Geral da Arquitetura
- **Backend:** PHP 8.3 + Laravel 12 + Sanctum (autenticação SPA stateful / token).
- **Banco de Dados:** PostgreSQL 16 com **Row Level Security (RLS)** forçado em todas as tabelas multi-tenant.
- **Cache, Sessão e Filas:** Redis 7 (produção/homologação) / Database/Array (desenvolvimento/testes).
- **Frontend:** Vue 3 + Vite + Pinia + Vue Router + Vuetify 3.
- **Infraestrutura:** Docker multi-stage, Nginx (HTTPS/TLS + rate limiting + SPA), Queue Worker, Scheduler e GitHub Actions (CI/CD).

---

## 2. Isolamento Multi-Tenant e Segurança
1. `EnsureTenantContext` (`tenant`): autentica o usuário, valida status ativo do usuário e da organização, inicializa `TenantContext` e configura `app.current_organization_id` na sessão PostgreSQL (`PostgresRls`).
2. `EnsureActiveSubscription` (`subscription.active`): bloqueia rotas operacionais com HTTP `402` (`subscription_suspended`) quando a assinatura da clínica está `suspended` ou `cancelled`, mantendo `/api/user` e `/api/subscription` liberados.
3. `EnsureUnitAccess` (`unit.access`): garante vínculo ativo do usuário com unidade da organização e valida `X-Unit-Id`.
4. `EnsurePermission` (`permission:...`): aplica RBAC granular conforme `RoleCatalog`.
5. `EnsureSuperAdmin` (`super.admin`): restringe `/api/platform/*` exclusivamente a `users.is_super_admin = true`.

---

## 3. Mapa Resumido da API (`/api`)

| Módulo | Rotas Principais |
|---|---|
| Saúde | `GET /api/health` |
| Sessão | `GET /api/user`, `POST /login`, `POST /logout` |
| Organização e Unidades | `GET/PUT /api/organization`, `CRUD /api/units`, `CRUD /api/roles`, `CRUD /api/users` |
| Operação Clínica (Parte 2) | `CRUD /api/patients`, `CRUD /api/specialties`, `CRUD /api/services`, `CRUD /api/rooms`, `CRUD /api/professionals`, `GET/PUT /api/professionals/{id}/schedules`, `CRUD /api/appointments` (+ `availability`, `confirm`, `check-in`, `reschedule`, `cancel`, `no-show`, `start-attendance`, `complete`), `/api/medical-records` (+ `finalize`, `audits`, `attachments`) |
| Financeiro (Parte 3) | `CRUD /api/payment-methods`, `CRUD /api/financial-accounts` (+ `settle`, `cancel`), `GET /api/financial-reports/summary`, `GET /api/financial-reports/transactions` |
| Relatórios (Parte 3) | `GET /api/reports/overview`, `GET /api/reports/occupancy`, `GET /api/reports/units` |
| Notificações (Parte 3) | `GET /api/notifications`, `POST /api/notifications/{id}/retry` |
| Comercial SaaS (Parte 3) | `GET /api/subscription`; Fornecedor: `GET /api/platform/overview`, `CRUD /api/platform/plans`, `GET /api/platform/subscriptions`, `PUT .../plan`, `POST .../suspend`, `POST .../reactivate`, `POST .../invoices`, `POST /api/platform/invoices/{id}/pay`, `POST /api/platform/billing/process-overdue` |

---

## 4. Processos em Segundo Plano (Obrigatórios em Produção)
- **Worker de filas:** `php artisan queue:work --sleep=3 --tries=3 --max-time=3600` (processa `SendNotificationJob`).
- **Scheduler:** `php artisan schedule:work` (executa `notifications:send-reminders` de hora em hora e `subscriptions:process-billing` diariamente às 02:00).

---

## 5. Backups, Recuperação e CI/CD
- Backup: `./scripts/backup-postgres.sh` (gera dump `.dump`, tarball de anexos privados e `.sha256`).
- Restauração: `CONFIRM_RESTORE=YES ./scripts/restore-postgres.sh <arquivo.dump>`.
- Teste isolado de recuperação: `./scripts/test-backup-recovery.sh`.
- Teste de carga: `k6 run -e BASE_URL=... scripts/load-test-k6.js`.
- Pipelines: `.github/workflows/ci.yml` (testes SQLite + PostgreSQL 16 RLS + Frontend + Docker) e `.github/workflows/deploy.yml` (Homologação e Produção com aprovação).
