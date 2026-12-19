<?php

return [
    'title_suffix' => '· menuvilla',

    '403' => [
        'title' => 'Erişim izni yok',
        'heading' => 'Bu sayfaya erişiminiz yok',
        'message' => 'Bu işlemi yapmaya yetkiniz yok. Doğru hesapla giriş yaptığınızdan emin olun.',
    ],

    '404' => [
        'title' => 'Sayfa bulunamadı',
        'heading' => 'Sayfa bulunamadı',
        'message' => 'Aradığınız sayfa taşınmış, silinmiş ya da adresi yanlış yazılmış olabilir.',
    ],

    '419' => [
        'title' => 'Oturum sona erdi',
        'heading' => 'Oturumunuz sona erdi',
        'message' => 'Güvenliğiniz için oturumunuz sonlandırıldı. Lütfen giriş ekranına dönüp işleminizi tekrar deneyin.',
    ],

    '429' => [
        'title' => 'Çok fazla istek',
        'heading' => 'Çok fazla istek gönderdiniz',
        'message' => 'Lütfen kısa bir süre bekleyip tekrar deneyin.',
    ],

    '500' => [
        'title' => 'Sunucu hatası',
        'heading' => 'Beklenmeyen bir sorun oluştu',
        'message' => 'Şu anda teknik bir sorun yaşıyoruz. Lütfen birkaç dakika sonra tekrar deneyin.',
    ],

    '503' => [
        'title' => 'Hizmet kullanılamıyor',
        'heading' => 'Hizmet geçici olarak kullanılamıyor',
        'message' => 'Şu anda teknik bir sorun yaşıyoruz. Lütfen birkaç dakika sonra tekrar deneyin.',
    ],

    'unavailable' => [
        'title' => 'Sayfa şu anda kullanılamıyor',
        'heading' => 'Bu sayfa şu anda kullanılamıyor',
        'message' => 'Aradığınız menü geçici olarak yayında değil. Lütfen daha sonra tekrar deneyin.',
    ],

    'home' => 'Ana sayfaya dön',
    'login' => 'Giriş ekranına dön',
    'platform_login' => 'Platform girişine dön',

    'quota' => [
        'storage_limit' => 'Paketinizin depolama limitine ulaştınız. Devam etmek için görsel silin.',
        'subscription_required' => 'Bu işlem için aktif bir abonelik paketi gerekli.',
        'limit_reached' => 'Paketinizin :limit :unit limitine ulaştınız.',
        'units' => [
            'products' => 'ürün',
            'categories' => 'kategori',
            'pages' => 'sayfa',
            'storage_bytes' => 'depolama',
        ],
    ],

    'feature' => [
        'unavailable' => 'Bu özellik paketinizde kullanılamıyor (:feature).',
        'subscription_required' => 'Bu işlem için aktif bir abonelik gerekli.',
        'expired' => 'Aboneliğinizin süresi dolmuş. Devam etmek için paketinizi yenileyin.',
        'theme_locked' => 'Bu tema Plus paketten itibaren kullanılabilir.',
    ],

    'subscription' => [
        'already_active' => 'Tenant zaten aktif aboneliğe sahip; atama yerine değiştirme kullanın.',
        'no_active_assign_first' => 'Aktif abonelik yok; önce paket atayın.',
        'same_plan' => 'Aynı paket yeniden atanamaz.',
        'no_active_to_extend' => 'Uzatılacak aktif abonelik yok.',
        'ends_after_current' => 'Yeni bitiş mevcut bitişten sonra olmalı.',
        'ends_max_two_years' => 'Bitiş en fazla 2 yıl ileriye uzatılabilir.',
        'pending_confirm_extend' => 'Bekleyen değişiklik varken uzatma için açık onay gerekli.',
        'no_active_subscription' => 'Aktif abonelik yok.',
        'invalid_plan' => 'Geçersiz paket.',
        'invalid_plan_slug' => 'Geçersiz paket [:slug].',
        'passive_tenant' => 'Pasif işletmede abonelik işlemi yapılamaz.',
        'no_pending_cancel' => 'İptal edilecek bekleyen değişiklik yok.',
        'no_active_revoke' => 'Geri alınacak aktif abonelik yok.',
        'no_scheduled_cancel' => 'Bu abonelikte planlı iptal yok.',
        'no_active_cancel' => 'İptal edilecek aktif abonelik yok.',
        'simulation_locked' => 'Simülasyon kapalıyken periyot değişikliği planlanamaz.',
        'no_active_change_cycle' => 'Aktif abonelik yok; periyot değiştirilemez.',
        'plan_unresolvable' => 'Mevcut paket çözümlenemedi.',
        'same_plan_cycle' => 'Aynı paket ve periyot için işlem oluşturulamaz.',
        'cycle_only_endpoint' => 'Bu endpoint yalnızca aynı paket içinde periyot değişimi içindir.',
        'cancel_blocks_cycle' => 'Dönem sonu iptali varken periyot değişikliği planlanamaz; önce iptali geri alın.',
        'pending_confirm_change' => 'Bekleyen bir değişiklik var; değiştirmek için açık onay gerekli.',
        'simulation_locked_renew' => 'Simülasyon kapalıyken yenileme yapılamaz.',
        'passive_renew' => 'Pasif işletmenin aboneliği yenilenemez; önce işletme aktif edilmeli.',
        'invalid_renew_cycle' => 'Geçersiz yenileme periyodu.',
        'cancel_blocks_renew' => 'Dönem sonu iptali varken yenileme yapılamaz; önce iptali geri alın.',
        'pending_confirm_renew' => 'Bekleyen değişiklik varken yenileme için açık onay gerekli.',
        'subscription_unresolvable' => 'Mevcut abonelik çözümlenemedi.',
        'no_history_renew' => 'Yenilenecek abonelik geçmişi yok; önce ilk aktivasyon yapılmalı.',
        'history_plan_unresolvable' => 'Geçmiş paket çözümlenemedi.',
        'pending_confirm_admin' => 'Bekleyen değişiklik varken admin değişimi için açık onay gerekli.',
        'cancel_confirm_admin' => 'Dönem sonu iptali varken admin değişimi için açık onay gerekli.',
        'passive_operation' => 'Pasif işletmede abonelik işlemi yapılamaz.',
        'passive_change' => 'Pasif işletmede abonelik değiştirilemez.',
        'simulation_locked_upgrade' => 'Simülasyon kapalıyken paket yükseltilemez.',
        'simulation_locked_downgrade' => 'Simülasyon kapalıyken paket değişikliği planlanamaz.',
        'no_active_plan_downgrade' => 'Aktif abonelik yok; değişiklik planlanamaz.',
        'same_plan_downgrade' => 'Aynı paket için değişiklik planlanamaz.',
        'downgrade_only_endpoint' => 'Bu endpoint yalnızca paket düşürme planlaması içindir.',
        'cancel_blocks_downgrade' => 'Dönem sonu iptali varken değişiklik planlanamaz; önce iptali geri alın.',
        'already_cancel_scheduled' => 'Abonelik zaten dönem sonunda iptal planlı.',
        'pending_confirm_cancel' => 'Bekleyen değişiklik varken iptal için açık onay gerekli.',
        'no_active_first_activation' => 'Aktif abonelik yok; önce ilk aktivasyon yapılmalı.',
        'same_plan_upgrade' => 'Aynı paket için yükseltme oluşturulamaz.',
        'upgrade_only_endpoint' => 'Bu endpoint yalnızca paket yükseltme içindir.',
    ],
];
