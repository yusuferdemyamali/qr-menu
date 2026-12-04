<?php

namespace App\Modules\Themes;

use App\Modules\Menu\Support\PriceInput;
use App\Modules\Menu\Support\ProductAllergens;

/**
 * Preview-only synthetic demo menu (TEST + owner preview lane).
 *
 * Used ONLY when the owner opens the live appearance preview
 * (/yonetim/gorunum/onizleme) on a tenant whose real menu is empty, so the
 * preview iframe shows realistic content instead of a blank page. Never
 * persisted (no category/product rows are created), never mixed with real
 * rows, and never served on the public QR menu — the public path always
 * passes is_demo_preview=false with the untouched reader array.
 *
 * Shape matches BusinessMenuViewData::toArray() exactly; the $business header
 * is the tenant's real header passed through untouched.
 */
final class ThemeDemoMenu
{
    /**
     * @param  array{name: string, description: string|null, slug: string, logo_url: string|null, cover_url: string|null}  $business
     * @return array{business: array<string, mixed>, categories: array<int, array<string, mixed>>, is_empty: bool}
     */
    public static function forBusiness(array $business): array
    {
        /** @param list<string> $allergens */
        $product = static fn (
            int $id,
            string $name,
            string $description,
            string $price,
            ?string $imageUrl,
            string $ingredients,
            string $calories,
            array $allergens = [],
            bool $isAvailable = true,
        ): array => [
            'id' => $id,
            'name' => $name,
            'description' => $description,
            'ingredients' => $ingredients,
            'allergens' => ProductAllergens::labels($allergens),
            'calories' => $calories,
            'price' => PriceInput::stored($price),
            'price_formatted' => PriceInput::formatTr(PriceInput::stored($price)),
            'image_url' => $imageUrl,
            'is_available' => $isAvailable,
        ];

        return [
            'business' => $business,
            'categories' => [
                [
                    'id' => -1,
                    'name' => 'Kahveler',
                    'products' => [
                        $product(-1, 'Flat White', 'Çift shot espresso üzerine ipeksi kıvamda süt; dengeli ve yumuşak içim.', '135.00', '/demo/kahve.webp', 'Espresso, tam yağlı süt.', '110.00', ['milk']),
                        $product(-2, 'Iced Latte', 'Soğuk süt ve buz üzerinde espresso; yaz günleri için serinletici klasik.', '145.00', '/demo/filtre.webp', 'Espresso, süt, buz.', '125.00', ['milk']),
                        $product(-3, 'Americano', 'Uzun ve sade; çekirdeğin karakterini öne çıkaran filtre kahve sertliğinde.', '110.00', null, 'Espresso, sıcak su.', '5.00'),
                    ],
                ],
                [
                    'id' => -2,
                    'name' => 'Ana Yemekler',
                    'products' => [
                        $product(-4, 'Classic Burger', 'Izgara dana köfte, cheddar, karamelize soğan ve ev yapımı sos; patates kızartmasıyla.', '320.00', null, 'Buğday ekmeği, dana köfte, cheddar, soğan, hardallı sos ve patates.', '820.00', ['gluten', 'milk', 'mustard']),
                        $product(-5, 'Margherita Pizza', 'İnce hamur, San Marzano domates sosu, mozzarella ve taze fesleğen.', '285.00', null, 'Buğday unu, domates, mozzarella, fesleğen ve zeytinyağı.', '710.00', ['gluten', 'milk']),
                        $product(-6, 'Sezar Salata', 'Izgara tavuk, çıtır kruton, parmesan ve sezar sos ile taze marul.', '240.00', '/demo/tabak.webp', 'Marul, ızgara tavuk, buğday krutonu, parmesan ve yumurtalı ançüez sosu.', '430.00', ['gluten', 'eggs', 'fish', 'milk']),
                    ],
                ],
                [
                    'id' => -3,
                    'name' => 'Tatlılar',
                    'products' => [
                        $product(-7, 'San Sebastian', 'Akışkan kıvamlı, karamelize üst yüzeyli fırın cheesecake; günün favorisi.', '195.00', null, 'Krem peynir, krema, yumurta, şeker ve buğday unu.', '470.00', ['gluten', 'eggs', 'milk']),
                        $product(-8, 'Çikolatalı Brownie', 'Yoğun bitter çikolatalı, dışı çıtır içi nemli brownie; vanilyalı dondurmayla servis edilir.', '165.00', '/demo/kruvasan.webp', 'Soya lesitinli bitter çikolata, tereyağı, yumurta, şeker, buğday unu ve sütlü vanilyalı dondurma.', '530.00', ['gluten', 'eggs', 'soy', 'milk']),
                        $product(-9, 'Tiramisu', 'Kahveyle ıslatılmış kedi dili, mascarpone kreması ve kakao ile klasik İtalyan tatlısı.', '185.00', null, 'Buğday unlu kedi dili, espresso, mascarpone, yumurta, şeker ve kakao.', '410.00', ['gluten', 'eggs', 'milk'], false),
                    ],
                ],
            ],
            'is_empty' => false,
        ];
    }
}
