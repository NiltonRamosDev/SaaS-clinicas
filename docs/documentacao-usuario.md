# Manual do Usuário — SaaS de Gestão de Clínicas

## 1. Acesso e Seleção de Unidade
1. Acesse o sistema com seu e-mail e senha corporativos.
2. Caso tenha acesso a mais de uma unidade, utilize o seletor **Unidade** na barra superior para alternar o contexto operacional.

---

## 2. Perfis de Acesso
- **Proprietário / Administrador:** acesso completo à organização, unidades, usuários, perfis, cadastros clínicos, agenda, financeiro, relatórios, notificações e assinatura.
- **Recepção:** cadastro e edição de pacientes, agenda (agendamento, confirmação, check-in, remarcação, cancelamento), lançamentos/baixas financeiras e visualização de notificações. **Não possui acesso a prontuários.**
- **Profissional de Saúde:** agenda, início/conclusão de atendimentos e prontuário eletrônico completo (evolução, prescrições, anexos e finalização).
- **Colaborador:** consulta básica conforme permissões atribuídas.
- **Fornecedor SaaS (`super_admin`):** acesso adicional ao **Painel do Fornecedor** (`/fornecedor`).

---

## 3. Fluxos Operacionais Principais

### 3.1. Operação Clínica
- **Pré-requisitos antes do 1º agendamento:** certifique-se de ter cadastrados **Unidade ativa**, **Especialidades e Serviços** (com duração e valor padrão), **Salas por unidade** e **Profissionais** (vinculados à unidade/serviço e com **Grade de Horários** ativa).
- **Pacientes:** cadastre pacientes com CPF válido, telefone, e-mail e preferência de recebimento de lembretes (LGPD).
- **Agenda:** selecione unidade, paciente, serviço, profissional e sala, consulte disponibilidade em tempo real (com bloqueio automático de conflitos de profissional e sala), confirme presença, registre check-in, remarque ou cancele.
- **Prontuário Eletrônico:** registre evolução, sinais vitais, diagnóstico/CID, prescrições e anexos privados. Após **Finalizar**, o prontuário torna-se imutável e o agendamento é concluído automaticamente.

### 3.2. Gestão Financeira
- **Contas a Receber e a Pagar (`/financeiro`):** lance contas vinculadas ou avulsas, aplique descontos/multas, filtre por status/período e registre baixas parciais ou totais.
- **Formas de Pagamento:** configure meios de pagamento (PIX, Dinheiro, Cartão, Boleto, Convênio), taxas (%) e prazo de liquidação.
- **Relatórios Financeiros (`/relatorios-financeiros`):** acompanhe entradas, taxas, saídas, saldo líquido, fluxo de caixa diário e faturamento por unidade ou consolidado.

### 3.3. Relatórios, Notificações, Assinatura e Central de Ajuda
- **Relatórios e Indicadores (`/relatorios`):** consulte pacientes ativos/atendidos, taxa de cancelamentos e faltas, ocupação de profissionais e salas, faturamento, ticket médio e exporte em CSV.
- **Notificações (`/notificacoes`):** acompanhe os avisos automáticos enviados aos pacientes e reenvie eventuais falhas.
- **Assinatura e Plano (`/assinatura`):** visualize plano atual, dias restantes do período de teste de 14 dias, consumo de usuários/unidades, histórico de faturas e pague via PIX, boleto ou cartão (Asaas) com ativação/reativação automática.
- **Manual e Ajuda (`/ajuda`):** central de ajuda interativa dentro do sistema com checklist de primeiros passos, fluxo ponta a ponta, guia por perfil, busca instantânea, FAQ e botão de impressão/PDF.

### 3.4. Páginas Públicas (Divulgação e Auto-cadastro)
- **Landing Page (`/inicio`):** apresentação comercial do CliniGestão com planos e preços sincronizados em tempo real.
- **Auto-cadastro (`/cadastro`):** criação imediata da clínica com teste grátis de 14 dias (iniciando o prazo individualmente no ato do cadastro).
