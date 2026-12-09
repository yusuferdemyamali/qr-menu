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
 *
 * i18n Phase 01: demo copy (category/product names, descriptions,
 * ingredients) and system labels (allergen labels, price display) follow
 * the selected locale ('en' or 'tr'; anything else falls back to 'tr').
 * Real tenant data is never touched — only this synthetic demo varies.
 */
final class ThemeDemoMenu
{
    /**
     * @param  array{name: string, description: string|null, slug: string, logo_url: string|null, cover_url: string|null}  $business
     * @return array{business: array<string, mixed>, categories: array<int, array<string, mixed>>, is_empty: bool}
     */
    public static function forBusiness(array $business, ?string $locale = null): array
    {
        $locale = is_string($locale) ? strtolower(trim($locale)) : '';

        if ($locale !== 'en' && $locale !== 'tr') {
            $locale = strtolower(trim((string) app()->getLocale()));
        }

        if ($locale !== 'en' && $locale !== 'tr') {
            $locale = 'tr';
        }

        $copy = self::copy($locale);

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
            'allergens' => ProductAllergens::labelsFor($allergens, $locale),
            'calories' => $calories,
            'price' => PriceInput::stored($price),
            'price_formatted' => PriceInput::format(PriceInput::stored($price), $locale),
            'image_url' => $imageUrl,
            'is_available' => $isAvailable,
        ];

        return [
            'business' => $business,
            'categories' => [
                [
                    'id' => -1,
                    'name' => $copy['coffees'],
                    'products' => [
                        $product(-1, 'Flat White', $copy['flat_white_desc'], '135.00', '/demo/kahve.webp', $copy['flat_white_ing'], '110.00', ['milk']),
                        $product(-2, 'Iced Latte', $copy['iced_latte_desc'], '145.00', '/demo/filtre.webp', $copy['iced_latte_ing'], '125.00', ['milk']),
                        $product(-3, 'Americano', $copy['americano_desc'], '110.00', null, $copy['americano_ing'], '5.00'),
                    ],
                ],
                [
                    'id' => -2,
                    'name' => $copy['mains'],
                    'products' => [
                        $product(-4, 'Classic Burger', $copy['burger_desc'], '320.00', null, $copy['burger_ing'], '820.00', ['gluten', 'milk', 'mustard']),
                        $product(-5, 'Margherita Pizza', $copy['pizza_desc'], '285.00', null, $copy['pizza_ing'], '710.00', ['gluten', 'milk']),
                        $product(-6, $copy['caesar_name'], $copy['caesar_desc'], '240.00', '/demo/tabak.webp', $copy['caesar_ing'], '430.00', ['gluten', 'eggs', 'fish', 'milk']),
                    ],
                ],
                [
                    'id' => -3,
                    'name' => $copy['desserts'],
                    'products' => [
                        $product(-7, 'San Sebastian', $copy['sansebastian_desc'], '195.00', null, $copy['sansebastian_ing'], '470.00', ['gluten', 'eggs', 'milk']),
                        $product(-8, $copy['brownie_name'], $copy['brownie_desc'], '165.00', '/demo/kruvasan.webp', $copy['brownie_ing'], '530.00', ['gluten', 'eggs', 'soy', 'milk']),
                        $product(-9, 'Tiramisu', $copy['tiramisu_desc'], '185.00', null, $copy['tiramisu_ing'], '410.00', ['gluten', 'eggs', 'milk'], false),
                    ],
                ],
            ],
            'is_empty' => false,
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function copy(string $locale): array
    {
        if ($locale === 'en') {
            return [
                'coffees' => 'Coffees',
                'mains' => 'Mains',
                'desserts' => 'Desserts',
                'flat_white_desc' => 'Double espresso under silky milk; balanced and smooth.',
                'flat_white_ing' => 'Espresso, whole milk.',
                'iced_latte_desc' => 'Espresso over cold milk and ice; a cooling classic for summer days.',
                'iced_latte_ing' => 'Espresso, milk, ice.',
                'americano_desc' => 'Long and plain; filter-coffee strength that lets the bean character shine.',
                'americano_ing' => 'Espresso, hot water.',
                'burger_desc' => 'Grilled beef patty, cheddar, caramelized onions and house sauce; served with fries.',
                'burger_ing' => 'Wheat bread, beef patty, cheddar, onions, mustard sauce and potatoes.',
                'pizza_desc' => 'Thin crust, San Marzano tomato sauce, mozzarella and fresh basil.',
                'pizza_ing' => 'Wheat flour, tomatoes, mozzarella, basil and olive oil.',
                'caesar_name' => 'Caesar Salad',
                'caesar_desc' => 'Grilled chicken, crunchy croutons, parmesan and Caesar dressing over fresh lettuce.',
                'caesar_ing' => 'Lettuce, grilled chicken, wheat croutons, parmesan and egg-anchovy sauce.',
                'sansebastian_desc' => 'Baked cheesecake with a runny center and caramelized top; the favorite of the day.',
                'sansebastian_ing' => 'Cream cheese, cream, eggs, sugar and wheat flour.',
                'brownie_name' => 'Chocolate Brownie',
                'brownie_desc' => 'Intense dark-chocolate brownie, crisp outside and moist inside; served with vanilla ice cream.',
                'brownie_ing' => 'Dark chocolate with soy lecithin, butter, eggs, sugar, wheat flour and dairy vanilla ice cream.',
                'tiramisu_desc' => 'Classic Italian dessert with coffee-soaked ladyfingers, mascarpone cream and cocoa.',
                'tiramisu_ing' => 'Wheat ladyfingers, espresso, mascarpone, eggs, sugar and cocoa.',
            ];
        }

        return [
            'coffees' => 'Kahveler',
            'mains' => 'Ana Yemekler',
            'desserts' => 'Tatlılar',
            'flat_white_desc' => 'Çift shot espresso üzerine ipeksi kıvamda süt; dengeli ve yumuşak içim.',
            'flat_white_ing' => 'Espresso, tam yağlı süt.',
            'iced_latte_desc' => 'Soğuk süt ve buz üzerinde espresso; yaz günleri için serinletici klasik.',
            'iced_latte_ing' => 'Espresso, süt, buz.',
            'americano_desc' => 'Uzun ve sade; çekirdeğin karakterini öne çıkaran filtre kahve sertliğinde.',
            'americano_ing' => 'Espresso, sıcak su.',
            'burger_desc' => 'Izgara dana köfte, cheddar, karamelize soğan ve ev yapımı sos; patates kızartmasıyla.',
            'burger_ing' => 'Buğday ekmeği, dana köfte, cheddar, soğan, hardallı sos ve patates.',
            'pizza_desc' => 'İnce hamur, San Marzano domates sosu, mozzarella ve taze fesleğen.',
            'pizza_ing' => 'Buğday unu, domates, mozzarella, fesleğen ve zeytinyağı.',
            'caesar_name' => 'Sezar Salata',
            'caesar_desc' => 'Izgara tavuk, çıtır kruton, parmesan ve sezar sos ile taze marul.',
            'caesar_ing' => 'Marul, ızgara tavuk, buğday krutonu, parmesan ve yumurtalı ançüez sosu.',
            'sansebastian_desc' => 'Akışkan kıvamlı, karamelize üst yüzeyli fırın cheesecake; günün favorisi.',
            'sansebastian_ing' => 'Krem peynir, krema, yumurta, şeker ve buğday unu.',
            'brownie_name' => 'Çikolatalı Brownie',
            'brownie_desc' => 'Yoğun bitter çikolatalı, dışı çıtır içi nemli brownie; vanilyalı dondurmayla servis edilir.',
            'brownie_ing' => 'Soya lesitinli bitter çikolata, tereyağı, yumurta, şeker, buğday unu ve sütlü vanilyalı dondurma.',
            'tiramisu_desc' => 'Kahveyle ıslatılmış kedi dili, mascarpone kreması ve kakao ile klasik İtalyan tatlısı.',
            'tiramisu_ing' => 'Buğday unlu kedi dili, espresso, mascarpone, yumurta, şeker ve kakao.',
        ];
    }
}
