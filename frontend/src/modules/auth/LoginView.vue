<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import ClinicCrossIcon from '@/components/ClinicCrossIcon.vue'

const router = useRouter()
const auth = useAuthStore()

const email = ref('')
const password = ref('')
const loading = ref(false)
const errorMessage = ref('')

async function submit() {
  errorMessage.value = ''
  loading.value = true

  try {
    await auth.login({
      email: email.value,
      password: password.value,
    })

    router.replace('/')
  } catch (error) {
    errorMessage.value =
      error.response?.data?.message ||
      'Não foi possível realizar o login. Verifique sua conexão.'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <v-container
    class="fill-height"
    fluid
  >
    <v-row
      align="center"
      justify="center"
    >
      <v-col
        cols="12"
        sm="8"
        md="5"
        lg="4"
      >
        <v-card
          rounded="xl"
          elevation="3"
          class="pa-6"
        >
          <div class="text-center mb-6">
            <div class="brand-icon mx-auto" style="width: 58px; height: 58px; border-radius: 14px;">
              <ClinicCrossIcon :size="38" />
            </div>

            <h1 class="text-h5 font-weight-bold mt-3">
              CliniGestão
            </h1>

            <p class="text-body-2 text-medium-emphasis mt-2">
              Entre com suas credenciais para continuar
            </p>
          </div>

          <v-alert
            v-if="errorMessage"
            type="error"
            variant="tonal"
            class="mb-4"
          >
            {{ errorMessage }}
          </v-alert>

          <v-form @submit.prevent="submit">
            <v-label class="mb-2">E-mail</v-label>

            <v-text-field
            v-model="email"
            type="email"
            placeholder="Digite seu e-mail"
            prepend-inner-icon="mdi-email-outline"
            variant="outlined"
            autocomplete="username"
            required
            />

            <v-label class="mb-2">Senha</v-label>

            <v-text-field
            v-model="password"
            type="password"
            placeholder="Digite sua senha"
            prepend-inner-icon="mdi-lock-outline"
            variant="outlined"
            autocomplete="current-password"
            required
            />

            <v-btn
              type="submit"
              color="primary"
              block
              size="large"
              :loading="loading"
              class="mt-2"
            >
              Entrar
            </v-btn>
          </v-form>

          <div class="text-center mt-5 text-body-2">
            Ainda não tem conta?
            <router-link to="/cadastro" class="text-primary font-weight-medium text-decoration-none">
              Testar grátis 14 dias
            </router-link>
            <div class="mt-1">
              <router-link to="/inicio" class="text-caption text-medium-emphasis text-decoration-none">
                Conhecer o CliniGestão e planos
              </router-link>
            </div>
          </div>
        </v-card>
      </v-col>
    </v-row>
  </v-container>
</template>
