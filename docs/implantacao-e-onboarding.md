# Processo de Implantação e Onboarding de Clínicas

## 1. Checklist de Implantação (Homologação e Produção)

### Infraestrutura Base
1. Provisionar servidor Linux com Docker e Docker Compose v2, firewall aberto apenas nas portas `80` e `443` (e SSH restrito).
2. Apontar DNS dos domínios (`app.seudominio.com.br` e `staging.seudominio.com.br`) para os respectivos servidores.
3. Emitir certificados SSL/TLS (Let's Encrypt/Certbot) e disponibilizá-los em `./docker/certs/fullchain.pem` e `privkey.pem`.
4. Copiar `backend/.env.production.example` para `backend/.env` e preencher:
   - `APP_KEY` (`php artisan key:generate --show`);
   - Credenciais fortes de PostgreSQL (`DB_USERNAME` sem privilégio `BYPASSRLS`) e Redis (`REDIS_PASSWORD`);
   - Bucket S3 privado com criptografia para anexos clínicos (`FILESYSTEM_DISK=s3`);
   - Credenciais SMTP validadas com registros DNS SPF, DKIM e DMARC.
5. Subir os containers: `docker compose -f docker-compose.prod.yml up -d --build`.
6. Validar `https://app.seudominio.com.br/api/health` (HTTP `200`, `status: ok`).
7. Configurar cron no host para backup diário:
   `0 3 * * * cd /opt/saas-clinicas && ./scripts/backup-postgres.sh >> /var/log/saas-backup.log 2>&1`
8. Executar teste de recuperação isolado (`./scripts/test-backup-recovery.sh`) e teste de carga em homologação (`k6 run scripts/load-test-k6.js`).

---

## 2. Processo de Onboarding de Nova Clínica

1. **Provisionamento pelo Fornecedor:** criar a organização (gera automaticamente perfis padrão e assinatura `trialing` no plano padrão).
2. **Acesso Inicial:** criar o usuário **Proprietário** (`owner`) da clínica e orientar a troca imediata de senha.
3. **Configuração Estrutural (Clínica):**
   - Revisar dados da organização (`/organizacao`);
   - Cadastrar unidades de atendimento (`/unidades`) e salas (`/salas`);
   - Cadastrar equipe (`/usuarios`), vinculando perfis e unidades autorizadas.
4. **Configuração Clínica:**
   - Cadastrar especialidades e serviços com duração e valor (`/catalogo-clinico`);
   - Cadastrar profissionais e suas grades semanais de atendimento (`/profissionais`).
5. **Configuração Financeira e Validação:**
   - Revisar formas de pagamento e taxas (`/financeiro` → *Formas de Pagamento*);
   - Realizar um fluxo piloto completo (paciente teste → agendamento → confirmação/e-mail → prontuário → baixa financeira → conferência no relatório).
6. **Virada Comercial:** ao final do período de teste, confirmar o plano contratado no **Painel do Fornecedor** (`/fornecedor`) e emitir a primeira fatura.
