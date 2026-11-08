<?php

return [
    'required' => ':attribute alanı zorunludur.',
    'email' => ':attribute geçerli bir e-posta adresi olmalıdır.',
    'confirmed' => ':attribute onayı eşleşmiyor.',
    'min' => [
        'string' => ':attribute en az :min karakter olmalıdır.',
    ],
    'max' => [
        'string' => ':attribute en fazla :max karakter olabilir.',
    ],
    'regex' => ':attribute biçimi geçersiz.',
    'unique' => ':attribute zaten alınmış.',
    'string' => ':attribute metin olmalıdır.',

    'attributes' => [
        'business_name' => 'İşletme adı',
        'slug' => 'Subdomain',
        'name' => 'Ad',
        'email' => 'E-posta',
        'password' => 'Şifre',
        'token' => 'Sıfırlama kodu',
    ],
];
