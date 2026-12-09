<script setup>
import { onMounted, ref } from 'vue'
import api from '@/services/api'
import ClinicCrossIcon from '@/components/ClinicCrossIcon.vue'

const plans = ref([])
const loadingPlans = ref(false)

const highlights = [
  {
    icon: 'mdi-calendar-check-outline',
    title: 'Agenda sem conflitos',
    description:
      'Grade por profissional, sala e unidade, confirmação de presença, check-in, remarcação e controle de faltas.',
  },
  {
    icon: 'mdi-clipboard-pulse-outline',
    title: 'Prontuário eletrônico seguro',
    description:
      'Sigilo reforçado por perfil, finalização imutável, anexos privados e trilha completa de auditoria LGPD.',
  },
  {
    icon: 'mdi-cash-multiple',
    title: 'Gestão financeira integrada',
    description:
      'Contas a pagar e receber, formas de pagamento com taxas, fluxo de caixa e faturamento por unidade ou consolidado.',
  },
  {
    icon: 'mdi-chart-box-outline',
    title: 'Relatórios e indicadores',
    description:
      'Acompanhe ocupação de profissionais e salas, taxa de cancelamentos/no-show, ticket médio e faturamento em tempo real.',
  },
  {
    icon: 'mdi-bell-ring-outline',
    title: 'Notificações automáticas',
    description:
      'Confirmações, lembretes e avisos de cancelamento enviados aos pacientes respeitando o consentimento LGPD.',
  },
  {
    icon: 'mdi-shield-lock-outline',
    title: 'Isolamento multi-unidade',
    description:
      'Cada clínica opera em ambiente isolado com Row Level Security (PostgreSQL) e controle granular de permissões.',
  },
]

function fmtCurrency(v) {
  return Number(v || 0).toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' })
}

onMounted(async () => {
  loadingPlans.value = true
  try {
    const res = await api.get('/api/public/plans')
    plans.value = res.data?.data ?? []
  } catch {
    plans.value = []
  } finally {
    loadingPlans.value = false
  }
})
</script>

<template>
  <div class="landing-page">
    <!-- Barra superior -->
    <v-app-bar flat color="white" border="b">
      <v-container class="d-flex align-center py-0">
        <div class="d-flex align-center ga-3">
          <div class="brand-icon" style="width: 40px; height: 40px; border-radius: 10px;">
            <ClinicCrossIcon :size="26" />
          </div>
          <div>
            <div class="font-weight-bold text-subtitle-1" style="line-height: 1.1;">CliniGestão</div>
            <div class="text-caption text-medium-emphasis">Gestão inteligente de clínicas</div>
          </div>
        </div>

        <v-spacer />

        <div class="d-flex align-center ga-2">
          <v-btn variant="text" to="/login">Entrar</v-btn>
          <v-btn color="primary" variant="flat" to="/cadastro">
            Testar grátis 14 dias
          </v-btn>
        </div>
      </v-container>
    </v-app-bar>

    <!-- Hero -->
    <section class="py-16 bg-grey-lighten-5">
      <v-container>
        <v-row align="center" justify="center" class="text-center">
          <v-col cols="12" md="9" lg="8">
            <v-chip color="primary" variant="tonal" size="small" class="mb-4">
              14 dias grátis · Sem cartão de crédito · Multi-unidade
            </v-chip>

            <h1 class="text-h3 font-weight-bold mb-4" style="line-height: 1.2;">
              Organize agenda, prontuário e financeiro da sua clínica em um só lugar
            </h1>

            <p class="text-h6 font-weight-regular text-medium-emphasis mb-8">
              Plataforma SaaS pensada para clínicas médicas, odontológicas e multidisciplinares
              com segurança de nível hospitalar, auditoria LGPD e indicadores gerenciais em tempo real.
            </p>

            <div class="d-flex flex-wrap justify-center ga-3">
              <v-btn
                color="primary"
                size="x-large"
                variant="flat"
                prepend-icon="mdi-rocket-launch-outline"
                to="/cadastro"
              >
                Começar teste grátis de 14 dias
              </v-btn>
              <v-btn
                size="x-large"
                variant="outlined"
                color="primary"
                to="/login"
              >
                Já tenho conta
              </v-btn>
            </div>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Funcionalidades -->
    <section class="py-14 bg-white">
      <v-container>
        <div class="text-center mb-10">
          <h2 class="text-h4 font-weight-bold mb-2">Tudo que sua clínica precisa para crescer</h2>
          <p class="text-body-1 text-medium-emphasis">
            Da recepção ao consultório, do caixa aos relatórios consolidados.
          </p>
        </div>

        <v-row>
          <v-col v-for="item in highlights" :key="item.title" cols="12" sm="6" md="4">
            <v-card variant="outlined" rounded="xl" class="pa-6 h-100">
              <v-avatar color="primary" variant="tonal" size="48" rounded="lg" class="mb-4">
                <v-icon :icon="item.icon" size="26" />
              </v-avatar>
              <h3 class="text-subtitle-1 font-weight-bold mb-2">{{ item.title }}</h3>
              <p class="text-body-2 text-medium-emphasis mb-0">{{ item.description }}</p>
            </v-card>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Planos -->
    <section class="py-14 bg-grey-lighten-5" id="planos">
      <v-container>
        <div class="text-center mb-10">
          <h2 class="text-h4 font-weight-bold mb-2">Planos transparentes para cada fase</h2>
          <p class="text-body-1 text-medium-emphasis">
            Comece com teste gratuito e escolha o plano ideal para o tamanho da sua equipe.
          </p>
        </div>

        <v-progress-linear v-if="loadingPlans" indeterminate color="primary" class="mb-6" />

        <v-row justify="center">
          <v-col v-for="plan in plans" :key="plan.id" cols="12" sm="6" md="4">
            <v-card
              :variant="plan.slug === 'professional' ? 'elevated' : 'outlined'"
              :elevation="plan.slug === 'professional' ? 4 : 0"
              rounded="xl"
              class="pa-6 h-100 d-flex flex-column"
            >
              <div class="d-flex align-center justify-space-between mb-2">
                <span class="text-h6 font-weight-bold">{{ plan.name }}</span>
                <v-chip
                  v-if="plan.slug === 'professional'"
                  color="primary"
                  size="x-small"
                  variant="flat"
                >
                  Mais escolhido
                </v-chip>
              </div>

              <p class="text-body-2 text-medium-emphasis mb-4">
                {{ plan.description }}
              </p>

              <div class="mb-4">
                <span class="text-h4 font-weight-bold">{{ fmtCurrency(plan.price_monthly) }}</span>
                <span class="text-body-2 text-medium-emphasis">/mês</span>
                <div class="text-caption text-medium-emphasis mt-1">
                  ou {{ fmtCurrency(plan.price_yearly) }}/ano · {{ plan.trial_days }} dias grátis
                </div>
              </div>

              <v-divider class="mb-4" />

              <div class="text-body-2 mb-2">
                <v-icon icon="mdi-check-circle-outline" color="success" size="18" class="mr-2" />
                Até <strong>{{ plan.max_users ?? 'ilimitados' }}</strong> usuários ativos
              </div>
              <div class="text-body-2 mb-4">
                <v-icon icon="mdi-check-circle-outline" color="success" size="18" class="mr-2" />
                Até <strong>{{ plan.max_units ?? 'ilimitadas' }}</strong> unidade(s)
              </div>

              <v-spacer />

              <v-btn
                :color="plan.slug === 'professional' ? 'primary' : 'primary'"
                :variant="plan.slug === 'professional' ? 'flat' : 'outlined'"
                block
                size="large"
                :to="{ path: '/cadastro', query: { plano: plan.slug } }"
              >
                Testar {{ plan.name }} grátis
              </v-btn>
            </v-card>
          </v-col>
        </v-row>
      </v-container>
    </section>

    <!-- Rodapé -->
    <footer class="py-8 bg-white border-t">
      <v-container class="d-flex flex-wrap align-center justify-space-between ga-3">
        <div class="text-body-2 text-medium-emphasis">
          © {{ new Date().getFullYear() }} CliniGestão · Gestão inteligente de clínicas
        </div>
        <div class="d-flex ga-4">
          <router-link to="/login" class="text-body-2 text-primary text-decoration-none">
            Acessar sistema
          </router-link>
          <router-link to="/cadastro" class="text-body-2 text-primary text-decoration-none">
            Criar conta grátis
          </router-link>
        </div>
      </v-container>
    </footer>
  </div>
</template>
