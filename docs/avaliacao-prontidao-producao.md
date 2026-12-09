# Avaliação Final de Prontidão para Produção — SaaS de Gestão de Clínicas

**Data da avaliação:** 07/12/2026  
**Veredito atual:** **APTO PARA HOMOLOGAÇÃO / PILOTO CONTROLADO — NÃO DECLARAR PRONTO PARA COMERCIALIZAÇÃO ABERTA** até a conclusão das validações em infraestrutura real listadas na Seção 3.

---

## 1. Evidências de Testes Executados (Regressão Completa Partes 1, 2 e 3)

| Suíte | Comando | Resultado | Cobertura |
|---|---|---|---|
| **Backend PHPUnit (SQLite)** | `php artisan test` | ✅ **55/55 testes passando** (465 asserções, 0 falhas) | Partes 1, 2 e 3 integradas |
| **Backend PHPUnit (PostgreSQL 16 + RLS real)** | `DB_CONNECTION=pgsql php artisan test` (role `saas_app` `NOSUPERUSER NOBYPASSRLS`) | ✅ **55/55 testes passando** (465 asserções, 0 falhas) | Isolamento multi-tenant com `FORCE ROW LEVEL SECURITY` real |
| **Backup e Restauração (PostgreSQL 16)** | `pg_dump -Fc` + `sha256sum` + `pg_restore` em banco isolado | ✅ **37 tabelas, 25 políticas RLS e 3 planos restaurados** | Integridade completa de schema, dados e RLS |
| **Build Docker Produção (Backend e Frontend)** | `docker build -f backend/Dockerfile.prod` e `frontend/Dockerfile.prod` | ✅ Ambas as imagens geradas sem erros | PHP 8.3 FPM Alpine + Nginx 1.27 Alpine |
| **Frontend Vitest** | `npm.cmd run test:unit -- --run` | ✅ **4/4 arquivos** (6/6 testes passando) | Auth store, guardas de router (todas as rotas), formatadores |
| **Build Frontend Produção** | `npm.cmd run build` | ✅ Concluído em 1,43s (0 erros) | Todos os módulos Vue 3 / Vuetify 3 |
| **Validação Docker Compose** | `docker compose -f docker-compose.prod.yml config -q` e `staging` | ✅ `prod=0` e `staging=0` | Sintaxe e serviços de produção e homologação |

### Escopo Validado Ponta a Ponta nos Testes Automatizados
- **Organizações e Unidades (Parte 1):** provisionamento automático com perfis padrão + assinatura trial, CRUD de unidades, bloqueio de acesso sem unidade vinculada e limites por plano.
- **Usuários e Permissões (Parte 1):** RBAC granular (`RoleCatalog`), escalação de privilégio bloqueada (`403`), acesso não autenticado bloqueado (`401`) em todas as rotas.
- **Pacientes (Parte 1/2/3):** validação de CPF, consentimento LGPD (`accepts_notifications`), isolamento por organização.
- **Profissionais, Catálogo e Salas (Parte 2):** especialidades, serviços, salas, profissionais e grades semanais.
- **Agenda (Parte 2):** disponibilidade, prevenção de conflitos de profissional/sala, ciclo completo (`scheduled` → `confirmed` → `checked_in` → `in_attendance` → `completed`, remarcação, cancelamento e no-show).
- **Atendimento e Prontuário (Parte 2):** sigilo reforçado (recepção/colaborador bloqueados), imutabilidade após finalização, anexos privados e trilha de auditoria LGPD.
- **Financeiro (Parte 3):** contas a receber e a pagar, formas de pagamento com taxas/prazos, baixas parciais e totais, cálculo de líquido, fluxo de caixa e relatórios por unidade e consolidado.
- **Relatórios e Indicadores (Parte 3):** pacientes, atendimentos, agendamentos, taxas de cancelamento e falta, ocupação de profissionais e salas, faturamento, ticket médio e comparativo por unidade.
- **Notificações (Parte 3):** disparos automáticos na criação, confirmação, remarcação e cancelamento, comando idempotente de lembretes, respeito ao opt-out LGPD, falha explícita de canal não configurado e reenvio.
- **Gestão Comercial SaaS (Parte 3):** planos, período de teste, enforcement de limites de usuários e unidades (`422`), faturas, inadimplência automática, suspensão (`402`) e reativação, painel do fornecedor restrito a `super_admin`.
- **Isolamento Multi-Tenant:** testado em todos os módulos + bloqueio de `X-Unit-Id` forjado (`403`) + 404 cross-tenant em endpoints com ID.
- **Monitoramento:** `GET /api/health` validando banco, cache e storage sem vazamento de segredos.

---

## 2. O Que Ainda Exige Validação Antes da Comercialização

1. **Teste de Carga Real em Homologação:** executar `k6 run scripts/load-test-k6.js` contra o servidor de homologação para validar `p95 < 500ms`, pool de conexões PostgreSQL/PHP-FPM e relatórios com alto volume.
2. **E-mail Transacional Real (SMTP):** configurar provedor SMTP real com SPF, DKIM e DMARC e validar entrega fora de spam.
3. **WhatsApp (opcional):** mantido desligado por padrão (`NOTIFY_WHATSAPP_ENABLED=false`). Só ativar após contratação da WhatsApp Business API, aprovação de templates e implementação do driver real.
4. **Gateway de Pagamento SaaS (opcional/comercial):** cobrança de assinaturas opera com controle manual pelo painel do fornecedor; se houver cobrança recorrente automatizada (cartão/PIX/boleto), integrar gateway (ex.: Asaas/Stripe) com webhooks assinados.
5. **Subida em Servidor Linux com HTTPS Real:** validar `docker-compose.prod.yml` com certificados Let's Encrypt reais, cron de backup com role dedicada (`DB_BACKUP_USER` com `BYPASSRLS`), worker `queue` e `scheduler` operando continuamente.
6. **Conformidade Jurídica LGPD:** publicar Política de Privacidade, Termos de Uso, DPA com clínicas, nomear DPO e aprovar fluxo formal de atendimento aos direitos do titular (portabilidade/anonimização) conforme `docs/revisao-lgpd.md`.

---

## 3. Riscos Remanescentes

| Risco | Impacto | Probabilidade | Mitigação |
|---|---|---|---|
| Usuário PostgreSQL em produção com privilégio `SUPERUSER`/`BYPASSRLS` | Alto (anularia RLS no banco) | Média | Criar role dedicada sem `BYPASSRLS` na implantação |
| Falha silenciosa do worker de fila ou scheduler | Médio (lembretes e inadimplência param) | Média | Monitorar processos Docker + alertas de fila acumulada |
| Crescimento de volume nos relatórios gerenciais/financeiros | Médio (lentidão em consultas de período longo) | Média | Executar k6 em homologação; adicionar índices compostos/cache se necessário |
| Fuso horário (`APP_TIMEZONE=UTC` vs. `America/Sao_Paulo`) em filtros de data de fim de dia | Baixo/Médio (divergência de fronteira de dia após 21h BRT) | Média | Padronizar `APP_TIMEZONE=America/Sao_Paulo` em homologação/produção e validar relatórios noturnos |
| Ausência de gateway de pagamento integrado para assinaturas | Baixo/Médio (operação manual de cobrança) | Alta | Aceitável para piloto inicial; planejar integração na fase pós-piloto |
