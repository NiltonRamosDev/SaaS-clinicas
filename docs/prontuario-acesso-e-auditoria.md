# Regras de Acesso, LGPD e Auditoria do Prontuário Eletrônico

Este documento define as regras obrigatórias de segurança, privacidade (LGPD), controle de acesso e rastreabilidade aplicadas aos módulos de **Atendimento e Prontuário** antes de sua implementação.

---

## 1. Classificação dos Dados e Base Legal (LGPD)

- Os registros clínicos (anamnese, sinais vitais, evolução clínica, diagnósticos, prescrições, solicitações de exames e anexos) constituem **dados pessoais sensíveis referentes à saúde** (LGPD, Art. 5º, II e Art. 11).
- O tratamento ocorre exclusivamente no âmbito da **tutela da saúde** e execução de serviços assistenciais da organização contratante, com **minimização de exposição**, **segregação de funções** e **rastreabilidade completa**.

---

## 2. Isolamento Multi-Tenant e Controle por Unidade

1. **Isolamento por Organização (`organization_id`)**:
   - Todas as tabelas clínicas (`professionals`, `specialties`, `services`, `rooms`, `appointments`, `medical_records`, `medical_record_attachments`, `medical_record_audits`) utilizam o trait `BelongsToOrganization`, chaves estrangeiras compostas `(entidade_id, organization_id)` e **Row-Level Security (RLS) forçada no PostgreSQL 17** (`ENABLE` + `FORCE ROW LEVEL SECURITY`).
   - Nenhum registro clínico pode ser consultado, criado, alterado ou baixado sem contexto organizacional válido (`EnsureTenantContext`).

2. **Controle por Unidade (`unit.access` e `unit_user`)**:
   - O usuário autenticado só pode visualizar ou registrar atendimentos/prontuários se possuir ao menos uma unidade ativa vinculada em `unit_user` (`EnsureUnitAccess`).
   - Quando o cabeçalho `X-Unit-Id` é informado, o acesso é restringido à unidade autorizada; tentativas de uso de unidade não vinculada ou de outra organização retornam `HTTP 403`.
   - Ao criar um prontuário vinculado a um agendamento (`appointment_id`), o prontuário herda obrigatoriamente `organization_id`, `unit_id`, `patient_id` e `professional_id` consistentes com o agendamento.

---

## 3. Matriz de Permissões e Segregação de Funções

As permissões de prontuário são granulares e separadas das permissões administrativas/recepção:

| Permissão | Finalidade | Perfis padrão |
|---|---|---|
| `medical_records.view` | Consultar histórico clínico e detalhes de prontuário do paciente | `owner`, `admin`, `professional` |
| `medical_records.create` | Iniciar/registrar novo atendimento no prontuário | `owner`, `admin`, `professional` |
| `medical_records.update` | Editar prontuário **enquanto em rascunho (`draft`)** | `owner`, `admin`, `professional` |
| `medical_records.finalize` | Finalizar e assinar atendimento (torna o registro **imutável**) | `owner`, `admin`, `professional` |
| `medical_records.attachments` | Enviar, listar e baixar anexos clínicos privados | `owner`, `admin`, `professional` |
| `medical_records.audit` | Consultar trilha de auditoria de acessos e alterações | `owner`, `admin` |

**Restrição explícita de sigilo**:
- Os perfis `receptionist` e `staff` **não possuem** nenhuma permissão `medical_records.*`. A recepção visualiza pacientes e agenda, mas recebe `HTTP 403` ao tentar acessar qualquer endpoint de prontuário, anexos ou auditoria clínica.

---

## 4. Imutabilidade e Integridade Médico-Legal

1. **Ciclo de vida do registro clínico**:
   - `draft` (**Rascunho**): permite edição do conteúdo clínico e inclusão/remoção de anexos enquanto o atendimento está em andamento.
   - `finalized` (**Finalizado**): registra `finalized_at` e `finalized_by_user_id`. Após finalizado:
     - **Bloqueio de edição**: qualquer tentativa de `PUT` no prontuário finalizado retorna `HTTP 422` (`"Prontuário já finalizado não pode ser alterado."`).
     - **Bloqueio de remoção de anexos**: anexos de prontuário finalizado não podem ser removidos.
     - Novas informações ou retificações devem ser registradas como **novo registro de evolução/atendimento** no histórico do paciente, preservando integralmente o histórico original.
2. **Vínculo com Agendamento**:
   - Quando um prontuário é criado a partir de um agendamento (`appointment_id`), o sistema valida compatibilidade de `patient_id`, `unit_id` e `professional_id`, garantindo um atendimento consistente (permitindo transicionar o agendamento para `in_attendance` ao iniciar e `completed` ao finalizar).

---

## 5. Segurança de Anexos Clínicos

- **Armazenamento privado**: arquivos são gravados exclusivamente no disco `local` (`storage/app/private/organizations/{organization_id}/medical-records/{medical_record_id}/`), fora de qualquer diretório público HTTP.
- **Validação estrita**: apenas extensões/MIME seguros (`pdf`, `png`, `jpg`, `jpeg`, `webp`, `doc`, `docx`) com limite máximo de `10 MB`.
- **Integridade**: o hash `sha256` do arquivo é calculado e persistido no momento do upload.
- **Entrega controlada**: downloads ocorrem somente via endpoint autenticado, com verificação de tenant, unidade, permissão `medical_records.attachments` e registro obrigatório em auditoria.

---

## 6. Trilha de Auditoria Imutável (`medical_record_audits`)

Todo evento relevante sobre prontuários é gravado na tabela append-only `medical_record_audits` (protegida por `organization_id` e RLS no PostgreSQL):

- **Eventos rastreados**:
  - `history_viewed`: listagem do histórico clínico de um paciente.
  - `viewed`: abertura de um registro específico de prontuário.
  - `created`: criação de novo registro de prontuário.
  - `updated`: alteração de registro em rascunho (registrando chaves alteradas em `metadata`).
  - `finalized`: finalização/assinatura do prontuário.
  - `attachment_uploaded`: upload de anexo (nome original, MIME, tamanho e `sha256`).
  - `attachment_downloaded`: download de anexo clínico.
  - `attachment_deleted`: remoção de anexo em rascunho.
- **Metadados obrigatórios**: `organization_id`, `unit_id`, `patient_id`, `medical_record_id`, `user_id`, `action`, `metadata` (sem expor segredos ou senhas), `ip_address`, `user_agent` e `created_at`.
- **Restrição de mutação**: não existem endpoints de atualização ou exclusão de logs de auditoria.
