<script setup>
import { computed, ref } from 'vue'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const search = ref('')
const selectedProfile = ref('all')

const profileOptions = [
  { value: 'all', label: 'Todos os perfis' },
  { value: 'admin', label: 'Proprietário / Administrador' },
  { value: 'receptionist', label: 'Recepção' },
  { value: 'professional', label: 'Profissional de Saúde' },
]

const onboardingChecklist = [
  {
    step: 1,
    title: 'Revise os dados da Organização',
    description: 'Preencha CNPJ/CPF, razão social, telefone e e-mail (o CPF/CNPJ é necessário para emissão de cobranças da assinatura).',
    to: '/organizacao',
    permission: 'organization.view',
  },
  {
    step: 2,
    title: 'Configure Unidades e Salas',
    description: 'Ajuste sua Unidade Matriz, crie novas unidades (conforme o limite do plano) e cadastre os consultórios/salas.',
    to: '/unidades',
    permission: 'units.view',
  },
  {
    step: 3,
    title: 'Cadastre Especialidades e Serviços',
    description: 'Defina os procedimentos, duração padrão em minutos e valor de referência.',
    to: '/catalogo-clinico',
    permission: 'services.view',
  },
  {
    step: 4,
    title: 'Cadastre Profissionais e Grades de Horários',
    description: 'Vincule cada profissional às especialidades, serviços, unidades e configure os dias/horários disponíveis na semana.',
    to: '/profissionais',
    permission: 'professionals.view',
  },
  {
    step: 5,
    title: 'Convide sua Equipe e revise Perfis',
    description: 'Crie contas para recepção, médicos e colaboradores, definindo o perfil de acesso e as unidades autorizadas.',
    to: '/usuarios',
    permission: 'users.view',
  },
  {
    step: 6,
    title: 'Confira as Formas de Pagamento',
    description: 'Revise PIX, Dinheiro, Cartão de Crédito/Débito, Boleto e suas taxas (%) para controle financeiro automático.',
    to: '/financeiro',
    permission: 'finance.view',
  },
]

const dailyFlow = [
  {
    step: '1',
    label: 'Base Clínica (1ª vez)',
    detail: 'Unidade, Serviço/Procedimento, Profissional (+ Grade) e Sala cadastrados',
  },
  {
    step: '2',
    label: 'Cadastro do Paciente',
    detail: 'CPF válido, contato e consentimento LGPD para avisos',
  },
  {
    step: '3',
    label: 'Agendamento',
    detail: 'Seleciona Unidade, Paciente, Serviço, Profissional e Sala sem conflitos',
  },
  {
    step: '4',
    label: 'Confirmação e Check-in',
    detail: 'Dispara e-mail automático e marca chegada na recepção',
  },
  {
    step: '5',
    label: 'Atendimento e Prontuário',
    detail: 'Registro sigiloso com anexos, auditoria e finalização imutável',
  },
  {
    step: '6',
    label: 'Financeiro e Relatórios',
    detail: 'Recebimento, fluxo de caixa e indicadores em tempo real',
  },
]

const modules = computed(() => {
  const list = [
    {
      id: 'dashboard',
      title: 'Dashboard (Visão Geral)',
      icon: 'mdi-view-dashboard-outline',
      to: '/',
      permission: null,
      profiles: ['admin', 'receptionist', 'professional'],
      summary: 'Painel inicial com indicadores reais da unidade selecionada.',
      steps: [
        'Use o seletor de Unidade na barra superior para alternar o contexto quando possuir acesso a mais de uma unidade.',
        'Alterne o filtro entre Hoje, Esta semana e Este mês para acompanhar agendamentos, confirmações e resumo financeiro (quando autorizado).',
      ],
    },
    {
      id: 'appointments',
      title: 'Agenda e Agendamentos',
      icon: 'mdi-calendar-month-outline',
      to: '/agenda',
      permission: 'appointments.view',
      profiles: ['admin', 'receptionist', 'professional'],
      summary: 'Controle completo de horários, disponibilidade e ciclo de vida das consultas.',
      steps: [
        'Pré-requisitos obrigatórios antes de agendar: ter cadastrados Unidade ativa, Especialidade e Serviço/Procedimento, Profissional (vinculado à unidade/serviço e com Grade de Horários ativa) e o Paciente.',
        'Clique em Novo Agendamento e escolha unidade, paciente, serviço, profissional, sala (opcional) e horário disponível.',
        'O sistema bloqueia automaticamente agendamentos fora da grade do profissional ou em conflito de profissional/sala.',
        'Use as ações rápidas do agendamento: Confirmar (envia e-mail ao paciente), Check-in (chegada na recepção), Remarcar (mantém histórico), Cancelar (com motivo e aviso por e-mail) ou registrar Falta (no-show).',
      ],
    },
    {
      id: 'medical-records',
      title: 'Prontuário Eletrônico e Auditoria LGPD',
      icon: 'mdi-clipboard-pulse-outline',
      to: '/prontuarios',
      permission: 'medical_records.view',
      profiles: ['admin', 'professional'],
      summary: 'Registro clínico sigiloso com imutabilidade após finalização e anexos privados.',
      steps: [
        'Apenas perfis com permissão clínica (ex.: Profissional de Saúde) acessam prontuários; Recepção e Colaborador são bloqueados automaticamente.',
        'Registre queixa principal, anamnese, sinais vitais, evolução clínica, diagnóstico/CID, prescrições e pedidos de exame.',
        'Envie anexos clínicos (exames/laudos) em armazenamento privado — o download exige autenticação e é auditado.',
        'Ao clicar em Finalizar, o prontuário torna-se imutável e o agendamento vinculado é marcado como Concluído automaticamente.',
        'Todas as visualizações, criações, edições, finalizações e downloads ficam gravados na trilha de auditoria LGPD.',
      ],
    },
    {
      id: 'patients',
      title: 'Pacientes',
      icon: 'mdi-account-group-outline',
      to: '/pacientes',
      permission: 'patients.view',
      profiles: ['admin', 'receptionist', 'professional'],
      summary: 'Cadastro centralizado de pacientes com validação de CPF e consentimento LGPD.',
      steps: [
        'Cadastre nome, nome social, CPF (validado automaticamente e único na organização), data de nascimento, telefone e e-mail.',
        'Use a opção "Autoriza receber lembretes e avisos de consulta" conforme o consentimento do paciente (LGPD). Se desativada, o sistema não envia comunicações automáticas.',
      ],
    },
    {
      id: 'professionals',
      title: 'Profissionais e Grade de Horários',
      icon: 'mdi-doctor',
      to: '/profissionais',
      permission: 'professionals.view',
      profiles: ['admin'],
      summary: 'Gestão do corpo clínico, conselhos profissionais e disponibilidade semanal.',
      steps: [
        'Cadastre o profissional com registro de conselho (CRM, CRO, CRP, etc.), especialidades, serviços realizados e unidades de atuação.',
        'Vincule o profissional a um usuário do sistema para que ele possa atender e registrar prontuários.',
        'Clique em Grade de Horários para definir os turnos de atendimento por dia da semana e unidade — esses horários alimentam a disponibilidade da Agenda e o cálculo de Ocupação nos Relatórios.',
      ],
    },
    {
      id: 'catalog',
      title: 'Especialidades, Serviços e Salas',
      icon: 'mdi-medical-bag',
      to: '/catalogo-clinico',
      permission: 'services.view',
      profiles: ['admin'],
      summary: 'Catálogo de procedimentos com duração, preço de referência e salas por unidade.',
      steps: [
        'Cadastre Especialidades e Serviços/Procedimentos informando duração padrão (em minutos) e valor.',
        'Em Salas (/salas), cadastre consultórios e salas de exame por unidade para evitar agendamentos simultâneos no mesmo espaço.',
      ],
    },
    {
      id: 'finance',
      title: 'Gestão Financeira e Relatórios Financeiros',
      icon: 'mdi-cash-multiple',
      to: '/financeiro',
      permission: 'finance.view',
      profiles: ['admin', 'receptionist'],
      summary: 'Contas a receber e a pagar, formas de pagamento com taxas, baixas e fluxo de caixa.',
      steps: [
        'Clique em Formas de Pagamento para configurar PIX, Dinheiro, Cartão de Crédito/Débito, Boleto, Convênio, taxas (%) e prazo de liquidação.',
        'Em Novo Lançamento, crie contas a receber (consultas/procedimentos) ou contas a pagar (aluguel, folha, fornecedores) com descontos ou juros.',
        'Clique no ícone de baixa para registrar recebimentos ou pagamentos (parciais ou totais); a taxa da forma de pagamento é calculada automaticamente no valor líquido.',
        'Acesse Relatórios Financeiros (/relatorios-financeiros) para ver fluxo de caixa diário, faturamento por unidade, visão consolidada da organização e recebimentos por forma de pagamento.',
      ],
    },
    {
      id: 'reports',
      title: 'Relatórios e Indicadores Gerenciais',
      icon: 'mdi-chart-box-outline',
      to: '/relatorios',
      permission: 'reports.view',
      profiles: ['admin'],
      summary: 'Indicadores clínicos, operacionais e financeiros com exportação CSV.',
      steps: [
        'Filtre por período e por unidade específica ou ative a Visão consolidada da organização.',
        'Acompanhe pacientes ativos/atendidos, taxa de conclusão, cancelamentos, faltas (no-show), ocupação de profissionais e salas, faturamento e ticket médio.',
        'Clique em Exportar CSV para baixar o comparativo por unidade em planilha.',
      ],
    },
    {
      id: 'notifications',
      title: 'Notificações Automáticas',
      icon: 'mdi-bell-ring-outline',
      to: '/notificacoes',
      permission: 'notifications.view',
      profiles: ['admin', 'receptionist'],
      summary: 'Histórico de e-mails de confirmação, lembretes e cancelamentos enviados aos pacientes.',
      steps: [
        'Os avisos são disparados automaticamente ao agendar, confirmar, remarcar ou cancelar uma consulta, além de lembretes automáticos antes do horário.',
        'Filtre por status (Enviado, Falhou, Não enviado) e use o botão Reenviar caso algum e-mail tenha falhado por indisponibilidade temporária.',
      ],
    },
    {
      id: 'admin',
      title: 'Unidades, Usuários, Perfis e Organização',
      icon: 'mdi-shield-account-outline',
      to: '/usuarios',
      permission: 'users.view',
      profiles: ['admin'],
      summary: 'Administração de acessos, permissões granulares e estrutura multi-unidade.',
      steps: [
        'Em Perfis e Permissões (/perfis), personalize o que cada perfil pode visualizar, criar ou editar.',
        'Em Usuários (/usuarios), cadastre a equipe e associe quais unidades cada usuário pode acessar.',
        'Em Organização (/organizacao), mantenha CNPJ/CPF e contatos atualizados.',
      ],
    },
    {
      id: 'subscription',
      title: 'Assinatura, Limites do Plano e Pagamentos',
      icon: 'mdi-credit-card-check-outline',
      to: '/assinatura',
      permission: 'subscription.view',
      profiles: ['admin'],
      summary: 'Acompanhamento do período de teste, consumo de limites e pagamento via PIX/Boleto/Cartão.',
      steps: [
        'Consulte quantos dias restam no seu período de teste de 14 dias e o consumo atual de usuários ativos e unidades ativas em relação ao limite do plano.',
        'Clique em Pagar / Contratar Plano para gerar cobrança via PIX (Copia e Cola), Boleto ou Cartão pelo gateway Asaas.',
        'Após a confirmação do pagamento, sua assinatura é ativada ou reativada automaticamente.',
      ],
    },
  ]

  if (auth.user?.is_super_admin) {
    list.push({
      id: 'platform',
      title: 'Painel do Fornecedor SaaS (Exclusivo Super Admin)',
      icon: 'mdi-shield-crown-outline',
      to: '/fornecedor',
      permission: null,
      profiles: ['admin'],
      summary: 'Gestão comercial de planos, assinaturas de todas as clínicas, inadimplência e faturas.',
      steps: [
        'Cadastre ou edite planos comerciais definindo valores mensais/anuais, limites de usuários/unidades e dias de teste.',
        'Acompanhe o MRR estimado, troque planos de clínicas, emita faturas, gere links Asaas, registre baixas manuais, suspenda ou reative assinaturas.',
      ],
    })
  }

  return list
})

const filteredModules = computed(() => {
  const term = search.value.trim().toLowerCase()
  return modules.value.filter((mod) => {
    const matchesProfile =
      selectedProfile.value === 'all' || mod.profiles.includes(selectedProfile.value)
    if (!matchesProfile) return false
    if (!term) return true
    const haystack = [mod.title, mod.summary, ...mod.steps].join(' ').toLowerCase()
    return haystack.includes(term)
  })
})

const faqs = [
  {
    q: 'Por que a Recepção não consegue abrir o Prontuário Eletrônico?',
    a: 'Para atender ao sigilo médico e à LGPD, o perfil Recepção não possui permissões do módulo de prontuários por padrão. Apenas Profissionais de Saúde e perfis clínicos autorizados podem visualizar e registrar evoluções.',
  },
  {
    q: 'É possível editar um prontuário depois de finalizado?',
    a: 'Não. Após a finalização, o prontuário torna-se imutável para garantir integridade clínica e jurídica. Caso precise complementar informações, crie um novo registro de evolução vinculado ao paciente.',
  },
  {
    q: 'O que acontece quando atinjo o limite de usuários ou unidades do meu plano?',
    a: 'O sistema informa que o limite de usuários ou unidades ativas foi atingido. Você pode inativar cadastros que não utiliza mais ou fazer upgrade de plano na tela Assinatura e Plano.',
  },
  {
    q: 'Quando começa a contar o teste grátis de 14 dias e o que acontece ao final?',
    a: 'Os 14 dias começam no momento do cadastro da sua clínica. Antes ou ao final do período, basta acessar Assinatura e Plano e contratar via PIX, boleto ou cartão. Caso não seja contratado após o prazo de carência, o acesso operacional é suspenso até a regularização (a tela de Assinatura continua acessível para pagamento e reativação automática).',
  },
  {
    q: 'Por que um paciente não recebeu o e-mail de confirmação ou lembrete?',
    a: 'Verifique na tela Notificações o motivo registrado: normalmente ocorre quando o paciente está sem e-mail cadastrado ou quando desativou o consentimento de notificações (LGPD) no cadastro de Pacientes.',
  },
]

function printManual() {
  window.print()
}
</script>

<template>
  <v-container fluid class="pa-6">
    <!-- Cabeçalho -->
    <div class="d-flex flex-wrap align-center mb-6 gap-3">
      <div>
        <h1 class="text-h6 font-weight-bold">Central de Ajuda e Manual do Sistema</h1>
        <p class="text-body-2 text-medium-emphasis mt-1">
          Guia completo de todas as funcionalidades, fluxo operacional e dúvidas frequentes do CliniGestão.
        </p>
      </div>
      <v-spacer />
      <v-btn
        variant="outlined"
        prepend-icon="mdi-printer-outline"
        @click="printManual"
      >
        Imprimir / Salvar PDF
      </v-btn>
    </div>

    <!-- Primeiros Passos (Configuração Obrigatória) -->
    <v-card class="mb-6" rounded="lg" variant="outlined">
      <v-card-title class="text-subtitle-2 py-3 px-4 d-flex align-center ga-2">
        <v-icon icon="mdi-rocket-launch-outline" color="success" size="20" />
        Primeiros Passos — Configuração Obrigatória Antes do Primeiro Agendamento
      </v-card-title>
      <v-divider />
      <v-card-text>
        <v-alert type="info" variant="tonal" density="compact" class="mb-4">
          Para realizar um agendamento, o sistema exige que estejam cadastrados: <strong>Unidade ativa</strong>,
          <strong>Serviço/Procedimento</strong>, <strong>Profissional (com Grade de Horários)</strong> e o
          <strong>Paciente</strong>. Siga a ordem abaixo na implantação inicial:
        </v-alert>
        <v-row dense>
          <v-col v-for="item in onboardingChecklist" :key="item.step" cols="12" md="6">
            <div class="d-flex align-start ga-3 pa-2">
              <v-avatar color="success" variant="tonal" size="30" class="font-weight-bold text-caption">
                {{ item.step }}
              </v-avatar>
              <div class="flex-grow-1">
                <div class="text-body-2 font-weight-bold">{{ item.title }}</div>
                <div class="text-caption text-medium-emphasis">{{ item.description }}</div>
              </div>
              <v-btn
                v-if="!item.permission || auth.can(item.permission)"
                :to="item.to"
                size="x-small"
                variant="tonal"
                color="primary"
              >
                Abrir
              </v-btn>
            </div>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Fluxo ponta a ponta -->
    <v-card class="mb-6" rounded="lg" variant="outlined">
      <v-card-title class="text-subtitle-2 py-3 px-4 d-flex align-center ga-2">
        <v-icon icon="mdi-transit-connection-variant" color="primary" size="20" />
        Fluxo Operacional Completo (Ponta a Ponta)
      </v-card-title>
      <v-divider />
      <v-card-text>
        <v-row dense>
          <v-col v-for="item in dailyFlow" :key="item.step" cols="12" sm="6" md="4" lg="2">
            <v-card variant="tonal" color="primary" rounded="lg" class="pa-3 h-100">
              <div class="text-caption font-weight-bold mb-1">PASSO {{ item.step }}</div>
              <div class="text-body-2 font-weight-bold mb-1">{{ item.label }}</div>
              <div class="text-caption">{{ item.detail }}</div>
            </v-card>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Busca e filtro de módulos -->
    <v-card class="mb-4" variant="outlined" rounded="lg">
      <v-card-text>
        <v-row dense align="center">
          <v-col cols="12" md="7">
            <v-text-field
              v-model="search"
              label="Buscar no manual (ex.: prontuário, PIX, ocupação, LGPD, agenda...)"
              prepend-inner-icon="mdi-magnify"
              density="compact"
              hide-details
              clearable
            />
          </v-col>
          <v-col cols="12" md="5">
            <v-select
              v-model="selectedProfile"
              :items="profileOptions"
              item-title="label"
              item-value="value"
              label="Filtrar por perfil"
              density="compact"
              hide-details
            />
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Manual por Módulo -->
    <v-expansion-panels variant="accordion" class="mb-6">
      <v-expansion-panel v-for="mod in filteredModules" :key="mod.id">
        <v-expansion-panel-title>
          <div class="d-flex align-center ga-3">
            <v-icon :icon="mod.icon" color="primary" size="22" />
            <div>
              <div class="font-weight-bold text-body-1">{{ mod.title }}</div>
              <div class="text-caption text-medium-emphasis">{{ mod.summary }}</div>
            </div>
          </div>
        </v-expansion-panel-title>
        <v-expansion-panel-text>
          <ul class="pl-5 mb-3 text-body-2">
            <li v-for="(step, idx) in mod.steps" :key="idx" class="mb-2">
              {{ step }}
            </li>
          </ul>
          <v-btn
            v-if="!mod.permission || auth.can(mod.permission)"
            :to="mod.to"
            size="small"
            color="primary"
            variant="tonal"
            prepend-icon="mdi-arrow-right"
          >
            Ir para {{ mod.title }}
          </v-btn>
        </v-expansion-panel-text>
      </v-expansion-panel>
    </v-expansion-panels>

    <!-- Perguntas Frequentes -->
    <v-card rounded="lg" variant="outlined">
      <v-card-title class="text-subtitle-2 py-3 px-4 d-flex align-center ga-2">
        <v-icon icon="mdi-frequently-asked-questions" color="info" size="20" />
        Perguntas Frequentes (FAQ)
      </v-card-title>
      <v-divider />
      <v-expansion-panels variant="accordion" flat>
        <v-expansion-panel v-for="faq in faqs" :key="faq.q">
          <v-expansion-panel-title class="font-weight-medium text-body-2">
            {{ faq.q }}
          </v-expansion-panel-title>
          <v-expansion-panel-text class="text-body-2 text-medium-emphasis">
            {{ faq.a }}
          </v-expansion-panel-text>
        </v-expansion-panel>
      </v-expansion-panels>
    </v-card>
  </v-container>
</template>
