<script setup>
import { onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import api from '@/services/api'
import ClinicCrossIcon from '@/components/ClinicCrossIcon.vue'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const plans = ref([])
const loading = ref(false)
const errorMessage = ref('')
const fieldErrors = ref({})

const form = ref({
  clinic_name: '',
  unit_name: 'Unidade Matriz',
  document: '',
  phone: '',
  owner_name: '',
  email: '',
  password: '',
  password_confirmation: '',
  plan_slug: typeof route.query.plano === 'string' ? route.query.plano : 'starter',
})

onMounted(async () => {
  try {
    const res = await api.get('/api/public/plans')
    plans.value = res.data?.data ?? []
    if (plans.value.length && !plans.value.some((p) => p.slug === form.value.plan_slug)) {
      form.value.plan_slug = plans.value.find((p) => p.is_default)?.slug ?? plans.value[0].slug
    }
  } catch {
    plans.value = []
  }
})

async function submit() {
  loading.value = true
  errorMessage.value = ''
  fieldErrors.value = {}
  try {
    await auth.register(form.value)
    router.replace('/')
  } catch (err) {
    if (err.response?.status === 422) {
      fieldErrors.value = err.response.data.errors ?? {}
      errorMessage.value = err.response.data.message || 'Revise os campos destacados.'
    } else {
      errorMessage.value =
        err.response?.data?.message || 'Não foi possível concluir o cadastro. Tente novamente.'
    }
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-container class="fill-height py-8" fluid>
    <v-row align="center" justify="center">
      <v-col cols="12" sm="10" md="7" lg="5">
        <v-card rounded="xl" elevation="3" class="pa-6">
          <div class="text-center mb-6">
            <div class="brand-icon mx-auto" style="width: 56px; height: 56px; border-radius: 14px;">
              <ClinicCrossIcon :size="36" />
            </div>
            <h1 class="text-h5 font-weight-bold mt-3">Crie sua conta no CliniGestão</h1>
            <p class="text-body-2 text-medium-emphasis mt-1">
              Comece seu teste gratuito de 14 dias agora mesmo. Sem cartão de crédito.
            </p>
          </div>

          <v-alert v-if="auth.isAuthenticated" type="info" variant="tonal" density="compact" class="mb-4">
            Você já está conectado como <strong>{{ auth.user?.name }}</strong>.
            <router-link to="/" class="text-primary font-weight-medium ml-1">Voltar ao painel</router-link>
          </v-alert>

          <v-alert v-if="errorMessage" type="error" variant="tonal" density="compact" class="mb-4">
            {{ errorMessage }}
          </v-alert>

          <v-form @submit.prevent="submit">
            <v-row dense>
              <v-col cols="12" md="7">
                <v-text-field
                  v-model="form.clinic_name"
                  label="Nome da clínica *"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="fieldErrors.clinic_name"
                  required
                />
              </v-col>
              <v-col cols="12" md="5">
                <v-text-field
                  v-model="form.unit_name"
                  label="Nome da 1ª unidade"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="fieldErrors.unit_name"
                />
              </v-col>

              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.document"
                  label="CNPJ ou CPF (opcional)"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="fieldErrors.document"
                />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.phone"
                  label="Telefone / WhatsApp"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="fieldErrors.phone"
                />
              </v-col>

              <v-col cols="12" v-if="plans.length">
                <v-select
                  v-model="form.plan_slug"
                  :items="plans"
                  :item-title="(p) => `${p.name} — ${p.trial_days} dias grátis (depois R$ ${Number(p.price_monthly).toFixed(2)}/mês)`"
                  item-value="slug"
                  label="Plano para o período de teste"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="fieldErrors.plan_slug"
                />
              </v-col>

              <v-col cols="12">
                <v-text-field
                  v-model="form.owner_name"
                  label="Seu nome completo *"
                  variant="outlined"
                  density="comfortable"
                  :error-messages="fieldErrors.owner_name"
                  required
                />
              </v-col>

              <v-col cols="12">
                <v-text-field
                  v-model="form.email"
                  type="email"
                  label="E-mail de acesso *"
                  variant="outlined"
                  density="comfortable"
                  autocomplete="email"
                  :error-messages="fieldErrors.email"
                  required
                />
              </v-col>

              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.password"
                  type="password"
                  label="Senha (mín. 8 caracteres) *"
                  variant="outlined"
                  density="comfortable"
                  autocomplete="new-password"
                  :error-messages="fieldErrors.password"
                  required
                />
              </v-col>
              <v-col cols="12" md="6">
                <v-text-field
                  v-model="form.password_confirmation"
                  type="password"
                  label="Confirmar senha *"
                  variant="outlined"
                  density="comfortable"
                  autocomplete="new-password"
                  required
                />
              </v-col>
            </v-row>

            <v-btn
              type="submit"
              color="primary"
              block
              size="large"
              :loading="loading"
              class="mt-2"
            >
              Começar teste grátis de 14 dias
            </v-btn>
          </v-form>

          <div class="text-center mt-5 text-body-2">
            Já possui conta?
            <router-link to="/login" class="text-primary font-weight-medium text-decoration-none">
              Entrar
            </router-link>
            ·
            <router-link to="/inicio" class="text-medium-emphasis text-decoration-none">
              Ver planos
            </router-link>
          </div>
        </v-card>
      </v-col>
    </v-row>
  </v-container>
</template>
