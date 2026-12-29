<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Default Gemini Model
    |--------------------------------------------------------------------------
    | Editable per-provider in the API Providers dashboard.
    */
    'default_gemini_model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),

    /*
    |--------------------------------------------------------------------------
    | Optional Initial Admin Seeder Credentials (never hardcoded in prod)
    |--------------------------------------------------------------------------
    */
    'seed_admin_email' => env('YUNCHOSINT_ADMIN_EMAIL', 'admin@yunchosint.test'),
    'seed_admin_password' => env('YUNCHOSINT_ADMIN_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Default HTTP Settings
    |--------------------------------------------------------------------------
    */
    'http' => [
        'user_agent' => env('YUNCHOSINT_USER_AGENT', 'yunchosint/1.0 (+portfolio-osint-research)'),
        'default_timeout' => 12,
        'default_cache_ttl_hours' => 24,
    ],

    /*
    |--------------------------------------------------------------------------
    | Official Assisted Portals (Manual Verification - No CAPTCHA Bypass)
    |--------------------------------------------------------------------------
    */
    'assisted_portals' => [
        [
            'slug' => 'portal_sri',
            'platform' => 'SRI en Línea',
            'url' => 'https://srienlinea.sri.gob.ec/sri-en-linea/inicio/NAT',
            'description' => 'Verificación manual de estado de RUC, razón social y obligaciones tributarias.',
        ],
        [
            'slug' => 'portal_senescyt',
            'platform' => 'SENESCYT / SNIESE',
            'url' => 'https://www.senescyt.gob.ec/consulta-titulos-web/faces/vista/consulta/consulta.xhtml',
            'description' => 'Consulta pública oficial de títulos nacionales y extranjeros.',
        ],
        [
            'slug' => 'portal_ant',
            'platform' => 'ANT Citaciones y Vehículos',
            'url' => 'https://consultaweb.ant.gob.ec/PortalWEB/paginas/clientes/clp_criterio_consulta.jsp',
            'description' => 'Verificación manual de citaciones, puntos y estado vehicular.',
        ],
        [
            'slug' => 'portal_satje',
            'platform' => 'Función Judicial / SATJE',
            'url' => 'https://procesosjudiciales.funcionjudicial.gob.ec/busqueda',
            'description' => 'Consulta oficial de causas judiciales públicas en Ecuador.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Public Platforms for Lightweight Username Probe
    |--------------------------------------------------------------------------
    */
    'username_platforms' => [
        ['name' => 'GitHub', 'url' => 'https://github.com/{username}', 'category' => 'code_repo'],
        ['name' => 'GitLab', 'url' => 'https://gitlab.com/{username}', 'category' => 'code_repo'],
        ['name' => 'Keybase', 'url' => 'https://keybase.io/{username}', 'category' => 'social_profile'],
        ['name' => 'Dev.to', 'url' => 'https://dev.to/{username}', 'category' => 'social_profile'],
        ['name' => 'Reddit', 'url' => 'https://www.reddit.com/user/{username}/about.json', 'category' => 'social_profile'],
        ['name' => 'Hacker News', 'url' => 'https://hacker-news.firebaseio.com/v0/user/{username}.json', 'category' => 'social_profile'],
        ['name' => 'npm', 'url' => 'https://www.npmjs.com/~{username}', 'category' => 'code_repo'],
        ['name' => 'PyPI', 'url' => 'https://pypi.org/user/{username}/', 'category' => 'code_repo'],
        ['name' => 'Docker Hub', 'url' => 'https://hub.docker.com/v2/users/{username}/', 'category' => 'code_repo'],
        ['name' => 'Medium', 'url' => 'https://medium.com/@{username}', 'category' => 'social_profile'],
        ['name' => 'Linktree', 'url' => 'https://linktr.ee/{username}', 'category' => 'social_profile'],
        ['name' => 'Telegram', 'url' => 'https://t.me/{username}', 'category' => 'social_profile'],
    ],

    /*
    |--------------------------------------------------------------------------
    | LOPDP Allowed Investigation Purposes
    |--------------------------------------------------------------------------
    */
    'purposes' => [
        'portfolio_demo' => 'Demostración técnica / portafolio (datos públicos)',
        'due_diligence' => 'Debida diligencia comercial / verificación de proveedor',
        'security_audit' => 'Auditoría de ciberseguridad / superficie de exposición autorizada',
        'academic_research' => 'Investigación académica / periodística en fuentes abiertas',
        'self_audit' => 'Auto-auditoría de huella digital propia',
    ],
];
