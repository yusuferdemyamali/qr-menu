import { Check, Minus } from 'lucide-react';

import { SectionCard } from '@/components/panel';
import { useTranslation } from '@/lib/i18n/use-translation';
import type { SubscriptionEntitlements } from '@/types/subscription';

function Row({
    label,
    value,
    included,
}: {
    label: string;
    value: string;
    included: boolean | null;
}) {
    const Icon = included === false ? Minus : Check;
    return (
        <li className="flex items-start gap-2.5 rounded-[12px] border border-border bg-card px-3.5 py-3">
            <span
                aria-hidden="true"
                className={
                    included === false
                        ? 'mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-muted text-muted-foreground'
                        : 'mt-0.5 grid size-5 shrink-0 place-items-center rounded-full bg-brand-success-surface text-brand-success'
                }
            >
                <Icon className="size-3.5" />
            </span>
            <span className="min-w-0">
                <span className="block text-sm font-semibold">{label}</span>
                <span className="mt-0.5 block text-[13px] leading-relaxed text-muted-foreground">
                    {value}
                </span>
            </span>
        </li>
    );
}

export function EntitlementList({
    entitlements,
}: {
    entitlements: SubscriptionEntitlements | null;
}) {
    const { t } = useTranslation('subscription');
    if (entitlements === null) {
        return (
            <SectionCard
                title={t('entitlements.title', {
                    defaultValue: 'Paket özellikleri',
                })}
                description={t('entitlements.description', {
                    defaultValue: 'Bu paketle gelen tasarım ve içerik hakları.',
                })}
            >
                <p className="text-sm leading-relaxed text-muted-foreground">
                    {t('entitlements.fetch_error', {
                        defaultValue:
                            'Özellik bilgisi alınamadı. Bağlantınızı kontrol edip sayfayı yenileyin.',
                    })}
                </p>
            </SectionCard>
        );
    }

    const themeValue =
        entitlements.allowedThemes === null
            ? t('entitlements.theme_unknown', {
                  defaultValue: 'Bilgi alınamadı',
              })
            : t('entitlements.theme_count', {
                  count: entitlements.allowedThemes.length,
                  defaultValue: `${entitlements.allowedThemes.length} hazır tema`,
              });

    return (
        <SectionCard
            title={t('entitlements.title', {
                defaultValue: 'Paket özellikleri',
            })}
            description={t('entitlements.description', {
                defaultValue: 'Bu paketle gelen tasarım ve içerik hakları.',
            })}
        >
            <ul className="grid gap-2.5 sm:grid-cols-2">
                <Row
                    label={t('entitlements.theme', {
                        defaultValue: 'Hazır tema',
                    })}
                    value={
                        entitlements.allowedThemes === null
                            ? themeValue
                            : t('entitlements.theme_available', {
                                  count: entitlements.allowedThemes.length,
                                  defaultValue: `${themeValue} kullanılabilir`,
                              })
                    }
                    included={entitlements.allowedThemes === null ? null : true}
                />
                <Row
                    label={t('entitlements.fonts', {
                        defaultValue: 'Yazı tipi',
                    })}
                    value={
                        entitlements.customFonts
                            ? t('entitlements.fonts_all', {
                                  defaultValue: 'Tüm yazı tipleri seçilebilir',
                              })
                            : t('entitlements.fonts_theme', {
                                  defaultValue: 'Temanın varsayılan yazı tipi',
                              })
                    }
                    included={entitlements.customFonts}
                />
                <Row
                    label={t('entitlements.colors', {
                        defaultValue: 'Renk özelleştirme',
                    })}
                    value={
                        entitlements.advancedColors
                            ? t('entitlements.colors_advanced', {
                                  defaultValue: 'Gelişmiş renk seçenekleri',
                              })
                            : t('entitlements.colors_basic', {
                                  defaultValue: 'Temel renk',
                              })
                    }
                    included={entitlements.advancedColors}
                />
                <Row
                    label={t('entitlements.branding', {
                        defaultValue: 'Marka ibaresi',
                    })}
                    value={
                        entitlements.removeBranding
                            ? entitlements.currentBranding
                                ? t('entitlements.branding_removable_visible', {
                                      defaultValue:
                                          'Kaldırılabilir (şu an menüde görünüyor)',
                                  })
                                : t('entitlements.branding_removed', {
                                      defaultValue: 'Kaldırılmış',
                                  })
                            : t('entitlements.branding_visible', {
                                  defaultValue: 'Menüde görünüyor',
                              })
                    }
                    included={entitlements.removeBranding}
                />
                <Row
                    label={t('entitlements.builder', {
                        defaultValue: 'Kendi temanı oluşturma',
                    })}
                    value={
                        entitlements.customThemeBuilder
                            ? t('entitlements.builder_on', {
                                  defaultValue: 'Açık',
                              })
                            : t('entitlements.builder_off', {
                                  defaultValue: 'Bu pakette kapalı',
                              })
                    }
                    included={entitlements.customThemeBuilder}
                />
            </ul>
        </SectionCard>
    );
}
