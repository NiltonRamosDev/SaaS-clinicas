# Revisão de Conformidade LGPD — SaaS de Gestão de Clínicas

## 1. Natureza dos Dados Tratados
A plataforma trata **dados pessoais** (nome, CPF, e-mail, telefone, data de nascimento) e **dados pessoais sensíveis de saúde** (prontuário eletrônico, anamnese, sinais vitais, CID, prescrições, exames e anexos clínicos), enquadrados no Art. 5º, II e Art. 11 da Lei nº 13.709/2018 (LGPD).

- **Controlador:** cada organização/clínica cliente.
- **Operador:** o fornecedor da plataforma SaaS.

---

## 2. Controles Técnicos Implementados

| Controle | Implementação | Situação |
|---|---|---|
| Isolamento multi-tenant em aplicação | Escopo global `BelongsToOrganization` + `TenantContext` | ✅ Implementado e testado |
| Isolamento multi-tenant em banco (PostgreSQL) | `ENABLE` e `FORCE ROW LEVEL SECURITY` em todas as tabelas de tenant | ✅ Implementado (validar em PostgreSQL de homologação/CI) |
| Controle de acesso por perfil e unidade (RBAC) | Permissões granulares (`RoleCatalog`) + `EnsurePermission` + `EnsureUnitAccess` | ✅ Implementado e testado |
| Sigilo de prontuário eletrônico | Recepção/colaborador bloqueados (`403`); finalização torna registro imutável | ✅ Implementado e testado |
| Trilha de auditoria de acessos clínicos | Tabela `medical_record_audits` (criação, visualização, edição, finalização, histórico, anexos) | ✅ Implementado e testado |
| Armazenamento privado de anexos | Disco privado (`storage/app/private` ou S3 privado sem URL pública), download autenticado | ✅ Implementado |
| Consentimento para comunicações | Campo `patients.accepts_notifications` (opt-out respeitado no envio de e-mail/WhatsApp) | ✅ Implementado e testado |
| Criptografia em trânsito | Nginx produção força HTTPS (TLS 1.2/1.3) + HSTS + cookies `Secure` e `HttpOnly` | ✅ Configurado (exige certificado SSL válido no host) |
| Proteção contra vazamento de credenciais | Senhas com hash bcrypt, ocultação em payloads JSON e `/api/health` sem segredos | ✅ Implementado e testado |

---

## 3. Pendências Jurídicas e Operacionais (Obrigatórias Antes da Comercialização)

Os itens abaixo **não podem ser resolvidos apenas por código** e exigem atuação jurídica/DPO e validação em infraestrutura:

1. **Encarregado (DPO) e Canal do Titular:** publicar política de privacidade, termos de uso, contrato de processamento de dados (DPA) entre fornecedor e clínicas, e canal oficial para solicitações de titulares.
2. **Direitos do Titular (Art. 18):** definir fluxo operacional/tela para **exportação estruturada (portabilidade)** e **anonimização/eliminação** de dados pessoais respeitando o prazo legal de guarda de prontuários médicos (Resolução CFM nº 1.821/2007 — mínimo de 20 anos).
3. **Criptografia em repouso:** habilitar criptografia de disco/volume no servidor PostgreSQL, nos buckets S3 de anexos e nos backups off-site (`--sse AES256`).
4. **Usuário de banco sem privilégio `BYPASSRLS`:** garantir que `DB_USERNAME` em produção não seja superusuário PostgreSQL, para que o RLS seja efetivamente aplicado mesmo em consultas diretas.
5. **Retenção e descarte de logs:** definir política de retenção para logs de aplicação, `notification_logs` e backups antigos.
6. **Plano de resposta a incidentes:** documentar procedimento de notificação à ANPD e aos controladores (clínicas) em caso de incidente de segurança.
