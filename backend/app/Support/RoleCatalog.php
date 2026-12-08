<?php

namespace App\Support;

final class RoleCatalog
{
    /**
     * Catálogo canônico de permissões do sistema.
     *
     * @return array<int, array{name: string, label: string, module: string, description: string}>
     */
    public static function permissions(): array
    {
        return [
            [
                'name' => 'dashboard.view',
                'label' => 'Visualizar painel',
                'module' => 'dashboard',
                'description' => 'Permite acessar o painel principal da clínica.',
            ],
            [
                'name' => 'organization.view',
                'label' => 'Visualizar organização',
                'module' => 'organization',
                'description' => 'Permite consultar os dados cadastrais da organização.',
            ],
            [
                'name' => 'organization.update',
                'label' => 'Editar organização',
                'module' => 'organization',
                'description' => 'Permite atualizar os dados cadastrais da organização.',
            ],
            [
                'name' => 'units.view',
                'label' => 'Visualizar unidades',
                'module' => 'units',
                'description' => 'Permite listar e visualizar unidades da organização.',
            ],
            [
                'name' => 'units.create',
                'label' => 'Cadastrar unidades',
                'module' => 'units',
                'description' => 'Permite cadastrar novas unidades na organização.',
            ],
            [
                'name' => 'units.update',
                'label' => 'Editar unidades',
                'module' => 'units',
                'description' => 'Permite editar e alterar a situação de unidades.',
            ],
            [
                'name' => 'users.view',
                'label' => 'Visualizar usuários',
                'module' => 'users',
                'description' => 'Permite listar e visualizar usuários da organização.',
            ],
            [
                'name' => 'users.create',
                'label' => 'Cadastrar usuários',
                'module' => 'users',
                'description' => 'Permite cadastrar novos usuários na organização.',
            ],
            [
                'name' => 'users.update',
                'label' => 'Editar usuários',
                'module' => 'users',
                'description' => 'Permite editar dados, perfil e situação de usuários.',
            ],
            [
                'name' => 'users.manage_units',
                'label' => 'Gerenciar unidades de usuários',
                'module' => 'users',
                'description' => 'Permite vincular ou desvincular unidades aos usuários.',
            ],
            [
                'name' => 'roles.view',
                'label' => 'Visualizar perfis e permissões',
                'module' => 'roles',
                'description' => 'Permite consultar perfis de acesso e suas permissões.',
            ],
            [
                'name' => 'roles.create',
                'label' => 'Cadastrar perfis',
                'module' => 'roles',
                'description' => 'Permite criar novos perfis de acesso na organização.',
            ],
            [
                'name' => 'roles.update',
                'label' => 'Editar perfis e permissões',
                'module' => 'roles',
                'description' => 'Permite editar perfis e suas permissões associadas.',
            ],
            [
                'name' => 'patients.view',
                'label' => 'Visualizar pacientes',
                'module' => 'patients',
                'description' => 'Permite pesquisar, listar e visualizar dados de pacientes.',
            ],
            [
                'name' => 'patients.create',
                'label' => 'Cadastrar pacientes',
                'module' => 'patients',
                'description' => 'Permite cadastrar novos pacientes na organização.',
            ],
            [
                'name' => 'patients.update',
                'label' => 'Editar pacientes',
                'module' => 'patients',
                'description' => 'Permite atualizar os dados de pacientes cadastrados.',
            ],
            // Parte 2 — Operação Clínica
            [
                'name' => 'professionals.view',
                'label' => 'Visualizar profissionais',
                'module' => 'professionals',
                'description' => 'Permite listar e visualizar profissionais, especialidades e agendas.',
            ],
            [
                'name' => 'professionals.create',
                'label' => 'Cadastrar profissionais',
                'module' => 'professionals',
                'description' => 'Permite cadastrar novos profissionais de saúde.',
            ],
            [
                'name' => 'professionals.update',
                'label' => 'Editar profissionais',
                'module' => 'professionals',
                'description' => 'Permite editar profissionais, vínculos e horários disponíveis.',
            ],
            [
                'name' => 'specialties.view',
                'label' => 'Visualizar especialidades',
                'module' => 'catalog',
                'description' => 'Permite listar e consultar especialidades médicas.',
            ],
            [
                'name' => 'specialties.create',
                'label' => 'Cadastrar especialidades',
                'module' => 'catalog',
                'description' => 'Permite cadastrar novas especialidades.',
            ],
            [
                'name' => 'specialties.update',
                'label' => 'Editar especialidades',
                'module' => 'catalog',
                'description' => 'Permite editar especialidades cadastradas.',
            ],
            [
                'name' => 'services.view',
                'label' => 'Visualizar serviços e procedimentos',
                'module' => 'catalog',
                'description' => 'Permite listar e consultar serviços, durações e valores.',
            ],
            [
                'name' => 'services.create',
                'label' => 'Cadastrar serviços e procedimentos',
                'module' => 'catalog',
                'description' => 'Permite cadastrar novos serviços e procedimentos.',
            ],
            [
                'name' => 'services.update',
                'label' => 'Editar serviços e procedimentos',
                'module' => 'catalog',
                'description' => 'Permite editar serviços, valores e unidades associadas.',
            ],
            [
                'name' => 'rooms.view',
                'label' => 'Visualizar salas',
                'module' => 'rooms',
                'description' => 'Permite consultar salas e recursos por unidade.',
            ],
            [
                'name' => 'rooms.create',
                'label' => 'Cadastrar salas',
                'module' => 'rooms',
                'description' => 'Permite cadastrar salas nas unidades.',
            ],
            [
                'name' => 'rooms.update',
                'label' => 'Editar salas',
                'module' => 'rooms',
                'description' => 'Permite atualizar dados, recursos e situação das salas.',
            ],
            [
                'name' => 'appointments.view',
                'label' => 'Visualizar agenda e agendamentos',
                'module' => 'appointments',
                'description' => 'Permite consultar agendamentos nas visões diária, semanal e mensal.',
            ],
            [
                'name' => 'appointments.create',
                'label' => 'Criar agendamentos',
                'module' => 'appointments',
                'description' => 'Permite agendar consultas e procedimentos.',
            ],
            [
                'name' => 'appointments.update',
                'label' => 'Gerenciar agendamentos',
                'module' => 'appointments',
                'description' => 'Permite remarcar, confirmar presença, registrar falta e cancelar agendamentos.',
            ],
            [
                'name' => 'appointments.attend',
                'label' => 'Realizar atendimento clínico',
                'module' => 'appointments',
                'description' => 'Permite iniciar e concluir o atendimento clínico de um agendamento.',
            ],
            [
                'name' => 'medical_records.view',
                'label' => 'Visualizar prontuários',
                'module' => 'medical_records',
                'description' => 'Permite consultar histórico clínico e registros de prontuário.',
            ],
            [
                'name' => 'medical_records.create',
                'label' => 'Registrar atendimentos no prontuário',
                'module' => 'medical_records',
                'description' => 'Permite criar evoluções, anamneses, diagnósticos e prescrições.',
            ],
            [
                'name' => 'medical_records.update',
                'label' => 'Editar prontuário em rascunho',
                'module' => 'medical_records',
                'description' => 'Permite editar registros de prontuário ainda não finalizados.',
            ],
            [
                'name' => 'medical_records.finalize',
                'label' => 'Finalizar prontuário',
                'module' => 'medical_records',
                'description' => 'Permite finalizar e tornar imutável um registro de prontuário.',
            ],
            [
                'name' => 'medical_records.attachments',
                'label' => 'Gerenciar anexos do prontuário',
                'module' => 'medical_records',
                'description' => 'Permite enviar e baixar anexos privados do prontuário.',
            ],
            [
                'name' => 'medical_records.audit',
                'label' => 'Auditar acessos ao prontuário',
                'module' => 'medical_records',
                'description' => 'Permite consultar a trilha de auditoria e rastreabilidade dos prontuários.',
            ],
            // Parte 3 — Gestão Financeira
            [
                'name' => 'finance.view',
                'label' => 'Visualizar financeiro',
                'module' => 'finance',
                'description' => 'Permite consultar contas a pagar/receber, formas de pagamento e fluxo de caixa.',
            ],
            [
                'name' => 'finance.create',
                'label' => 'Lançar contas financeiras',
                'module' => 'finance',
                'description' => 'Permite cadastrar contas a receber, contas a pagar e formas de pagamento.',
            ],
            [
                'name' => 'finance.update',
                'label' => 'Editar e cancelar lançamentos',
                'module' => 'finance',
                'description' => 'Permite editar, cancelar lançamentos e configurar formas de pagamento.',
            ],
            [
                'name' => 'finance.settle',
                'label' => 'Registrar recebimentos e pagamentos',
                'module' => 'finance',
                'description' => 'Permite baixar/liquidar contas a receber e contas a pagar.',
            ],
            [
                'name' => 'finance.reports',
                'label' => 'Visualizar relatórios financeiros',
                'module' => 'finance',
                'description' => 'Permite consultar fluxo de caixa, faturamento por unidade e relatórios financeiros.',
            ],
            // Parte 3 — Relatórios e Indicadores Gerenciais
            [
                'name' => 'reports.view',
                'label' => 'Visualizar relatórios gerenciais',
                'module' => 'reports',
                'description' => 'Permite consultar indicadores de pacientes, atendimentos, agenda, ocupação e faturamento consolidado.',
            ],
            // Parte 3 — Notificações
            [
                'name' => 'notifications.view',
                'label' => 'Visualizar notificações',
                'module' => 'notifications',
                'description' => 'Permite consultar o histórico de e-mails e mensagens enviados aos pacientes.',
            ],
            [
                'name' => 'notifications.manage',
                'label' => 'Gerenciar notificações',
                'module' => 'notifications',
                'description' => 'Permite reenviar notificações que falharam.',
            ],
            // Parte 3 — Gestão Comercial / Assinatura
            [
                'name' => 'subscription.view',
                'label' => 'Visualizar assinatura e plano',
                'module' => 'subscription',
                'description' => 'Permite consultar plano contratado, limites de uso, período de teste e faturas da assinatura.',
            ],
        ];
    }

    /**
     * Perfis padrão criados para cada organização.
     *
     * @return array<string, array{name: string, description: string, is_system: bool, permissions: array<int, string>|string}>
     */
    public static function defaultRoles(): array
    {
        return [
            'owner' => [
                'name' => 'Proprietário',
                'description' => 'Acesso administrativo completo à organização e todas as suas configurações.',
                'is_system' => true,
                'permissions' => '*',
            ],
            'admin' => [
                'name' => 'Administrador',
                'description' => 'Administração operacional de unidades, usuários, perfis, cadastros e operação clínica.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'organization.view',
                    'organization.update',
                    'units.view',
                    'units.create',
                    'units.update',
                    'users.view',
                    'users.create',
                    'users.update',
                    'users.manage_units',
                    'roles.view',
                    'roles.create',
                    'roles.update',
                    'patients.view',
                    'patients.create',
                    'patients.update',
                    'professionals.view',
                    'professionals.create',
                    'professionals.update',
                    'specialties.view',
                    'specialties.create',
                    'specialties.update',
                    'services.view',
                    'services.create',
                    'services.update',
                    'rooms.view',
                    'rooms.create',
                    'rooms.update',
                    'appointments.view',
                    'appointments.create',
                    'appointments.update',
                    'appointments.attend',
                    'medical_records.view',
                    'medical_records.create',
                    'medical_records.update',
                    'medical_records.finalize',
                    'medical_records.attachments',
                    'medical_records.audit',
                    'finance.view',
                    'finance.create',
                    'finance.update',
                    'finance.settle',
                    'finance.reports',
                    'reports.view',
                    'notifications.view',
                    'notifications.manage',
                    'subscription.view',
                ],
            ],
            'professional' => [
                'name' => 'Profissional de Saúde',
                'description' => 'Atendimento clínico, agenda própria e registro completo no prontuário eletrônico.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'patients.view',
                    'professionals.view',
                    'specialties.view',
                    'services.view',
                    'rooms.view',
                    'appointments.view',
                    'appointments.attend',
                    'medical_records.view',
                    'medical_records.create',
                    'medical_records.update',
                    'medical_records.finalize',
                    'medical_records.attachments',
                ],
            ],
            'receptionist' => [
                'name' => 'Recepção',
                'description' => 'Cadastro de pacientes, agenda e confirmação de presença (sem acesso a prontuários).',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'units.view',
                    'patients.view',
                    'patients.create',
                    'patients.update',
                    'professionals.view',
                    'specialties.view',
                    'services.view',
                    'rooms.view',
                    'appointments.view',
                    'appointments.create',
                    'appointments.update',
                    'finance.view',
                    'finance.create',
                    'finance.settle',
                    'notifications.view',
                ],
            ],
            'staff' => [
                'name' => 'Colaborador',
                'description' => 'Acesso básico de consulta às unidades vinculadas e pacientes.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view',
                    'patients.view',
                ],
            ],
        ];
    }

    /**
     * Permissões obrigatórias que não podem ser removidas do perfil owner.
     *
     * @return array<int, string>
     */
    public static function protectedOwnerPermissions(): array
    {
        return [
            'organization.view',
            'organization.update',
            'units.view',
            'units.create',
            'units.update',
            'users.view',
            'users.create',
            'users.update',
            'users.manage_units',
            'roles.view',
            'roles.create',
            'roles.update',
        ];
    }
}
