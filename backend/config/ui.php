<?php

return [
    'material_url_hosts' => array_values(array_filter(array_map(
        fn (string $host) => strtolower(trim($host)),
        explode(',', (string) env('MATERIAL_URL_HOSTS', '')),
    ))),

    /*
    | Кнопка «Войти с учётной записью ТюмГУ». Пока университетский вход (SSO) не подключён, адрес пустой,
    | и кнопка объясняет, что нужно войти по почте. Когда появится адрес SSO — впишите его в .env.
    */
    'sso_url' => env('UTMN_SSO_URL'),
];
