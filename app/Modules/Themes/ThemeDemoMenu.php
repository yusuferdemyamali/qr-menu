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
                        $product(-1, 'Flat White', $copy['flat_white_desc'], '135.00', '/demo-assets/kahve.webp', $copy['flat_white_ing'], '110.00', ['milk']),
                        $product(-2, 'Iced Latte', $copy['iced_latte_desc'], '145.00', '/demo-assets/filtre.webp', $copy['iced_latte_ing'], '125.00', ['milk']),
                        $product(-3, 'Americano', $copy['americano_desc'], '110.00', null, $copy['americano_ing'], '5.00'),
                        $product(-10, 'Turkish Coffee', $copy['turkish_coffee_desc'], '95.00', '/landing/approved/coffee.webp', $copy['turkish_coffee_ing'], '35.00'),
                    ],
                ],
                [
                    'id' => -2,
                    'name' => $copy['mains'],
                    'products' => [
                        $product(-4, 'Classic Burger', $copy['burger_desc'], '320.00', null, $copy['burger_ing'], '820.00', ['gluten', 'milk', 'mustard']),
                        $product(-5, 'Margherita Pizza', $copy['pizza_desc'], '285.00', '/landing/approved/food.webp', $copy['pizza_ing'], '710.00', ['gluten', 'milk']),
                        $product(-6, $copy['caesar_name'], $copy['caesar_desc'], '240.00', '/demo-assets/tabak.webp', $copy['caesar_ing'], '430.00', ['gluten', 'eggs', 'fish', 'milk']),
                        $product(-11, 'Club Sandwich', $copy['club_desc'], '260.00', '/landing/approved/food.webp', $copy['club_ing'], '780.00', ['gluten', 'eggs', 'mustard'], false),
                    ],
                ],
                [
                    'id' => -3,
                    'name' => $copy['desserts'],
                    'products' => [
                        $product(-7, 'San Sebastian', $copy['sansebastian_desc'], '195.00', null, $copy['sansebastian_ing'], '470.00', ['gluten', 'eggs', 'milk']),
                        $product(-8, $copy['brownie_name'], $copy['brownie_desc'], '165.00', '/demo-assets/kruvasan.webp', $copy['brownie_ing'], '530.00', ['gluten', 'eggs', 'soy', 'milk']),
                        $product(-9, 'Tiramisu', $copy['tiramisu_desc'], '185.00', null, $copy['tiramisu_ing'], '410.00', ['gluten', 'eggs', 'milk'], false),
                        $product(-12, 'Cheesecake', $copy['cheesecake_desc'], '185.00', null, $copy['cheesecake_ing'], '450.00', ['gluten', 'eggs', 'milk']),
                    ],
                ],
                [
                    'id' => -4,
                    'name' => $copy['breakfasts'],
                    'products' => [
                        $product(-13, 'Sucuk Menemen', $copy['menemen_desc'], '180.00', '/demo-assets/tabak.webp', $copy['menemen_ing'], '380.00', ['eggs']),
                        $product(-14, 'Avocado Toast', $copy['avocado_desc'], '220.00', '/demo-assets/tabak.webp', $copy['avocado_ing'], '340.00', ['gluten', 'sesame']),
                        $product(-15, 'Butter Croissant', $copy['croissant_desc'], '90.00', '/demo-assets/kruvasan.webp', $copy['croissant_ing'], '310.00', ['gluten', 'milk', 'eggs']),
                        $product(-16, 'Granola Bowl', $copy['granola_desc'], '175.00', null, $copy['granola_ing'], '420.00', ['gluten', 'milk', 'nuts']),
                    ],
                ],
                [
                    'id' => -5,
                    'name' => $copy['cold_drinks'],
                    'products' => [
                        $product(-17, 'Lemonade', $copy['lemonade_desc'], '120.00', null, $copy['lemonade_ing'], '140.00'),
                        $product(-18, 'Fresh Orange Juice', $copy['orange_juice_desc'], '130.00', null, $copy['orange_juice_ing'], '150.00'),
                        $product(-19, 'Iced Tea', $copy['iced_tea_desc'], '110.00', null, $copy['iced_tea_ing'], '90.00'),
                        $product(-20, 'Chocolate Milkshake', $copy['milkshake_desc'], '170.00', null, $copy['milkshake_ing'], '560.00', ['milk', 'soy']),
                    ],
                ],
                [
                    'id' => -6,
                    'name' => $copy['snacks'],
                    'products' => [
                        $product(-21, 'Truffle Fries', $copy['fries_desc'], '160.00', '/landing/approved/food.webp', $copy['fries_ing'], '520.00', ['milk']),
                        $product(-22, 'Hummus & Pita', $copy['hummus_desc'], '150.00', null, $copy['hummus_ing'], '410.00', ['sesame', 'gluten']),
                        $product(-23, 'Onion Rings', $copy['onion_rings_desc'], '140.00', null, $copy['onion_rings_ing'], '480.00', ['gluten', 'eggs']),
                        $product(-24, 'Garlic Bread', $copy['garlic_bread_desc'], '130.00', null, $copy['garlic_bread_ing'], '390.00', ['gluten', 'milk']),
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
                'breakfasts' => 'Breakfast',
                'cold_drinks' => 'Cold Drinks',
                'snacks' => 'Snacks & Sides',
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
                'turkish_coffee_desc' => 'Thick, aromatic coffee brewed in a cezve; served with Turkish delight.',
                'turkish_coffee_ing' => 'Finely ground Arabica, water, sugar (optional).',
                'club_desc' => 'Triple-decker with grilled chicken, smoked turkey, cheddar, lettuce and tomato; served with fries.',
                'club_ing' => 'Toast bread, grilled chicken, smoked turkey, cheddar, lettuce, tomato and potatoes.',
                'cheesecake_desc' => 'Creamy baked cheesecake on a biscuit base; topped with berry coulis.',
                'cheesecake_ing' => 'Cream cheese, eggs, sugar, wheat biscuits and mixed berries.',
                'menemen_desc' => 'Slow-cooked tomatoes and peppers with sucuk and free-range eggs; served with warm bread.',
                'menemen_ing' => 'Tomatoes, green peppers, sucuk, eggs, butter and olive oil.',
                'avocado_desc' => 'Smashed avocado on toasted sourdough with lemon, chili and sesame.',
                'avocado_ing' => 'Sourdough bread, avocado, lemon, olive oil and sesame.',
                'croissant_desc' => 'Flaky butter croissant, baked fresh every morning.',
                'croissant_ing' => 'Wheat flour, butter, milk and eggs.',
                'granola_desc' => 'Crunchy granola over strained yogurt with honey and seasonal fruit.',
                'granola_ing' => 'Oats, yogurt, honey, hazelnuts and seasonal fruit.',
                'lemonade_desc' => 'Fresh-squeezed lemons with mint and a touch of sugar; served over ice.',
                'lemonade_ing' => 'Lemon, mint, sugar and water.',
                'orange_juice_desc' => 'Freshly squeezed oranges, nothing else.',
                'orange_juice_ing' => 'Oranges.',
                'iced_tea_desc' => 'Cold-brewed black tea with peach and lemon; lightly sweetened.',
                'iced_tea_ing' => 'Black tea, peach, lemon and sugar.',
                'milkshake_desc' => 'Thick chocolate shake crowned with whipped cream.',
                'milkshake_ing' => 'Milk, chocolate with soy lecithin, vanilla ice cream and cream.',
                'fries_desc' => 'Crispy fries tossed in truffle oil with grated parmesan.',
                'fries_ing' => 'Potatoes, truffle oil and parmesan.',
                'hummus_desc' => 'Silky hummus with olive oil and paprika; served with warm pita.',
                'hummus_ing' => 'Chickpeas, tahini (sesame), olive oil and wheat pita.',
                'onion_rings_desc' => 'Beer-battered onion rings with smoky aioli.',
                'onion_rings_ing' => 'Onions, wheat flour, eggs and aioli.',
                'garlic_bread_desc' => 'Toasted ciabatta with garlic butter and melted mozzarella.',
                'garlic_bread_ing' => 'Wheat ciabatta, garlic, butter and mozzarella.',
            ];
        }

        return [
            'coffees' => 'Kahveler',
            'mains' => 'Ana Yemekler',
            'desserts' => 'Tatlılar',
            'breakfasts' => 'Kahvaltı',
            'cold_drinks' => 'Soğuk İçecekler',
            'snacks' => 'Atıştırmalıklar',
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
            'turkish_coffee_desc' => 'Cezvede pişmiş, yoğun aromalı Türk kahvesi; lokum ile servis edilir.',
            'turkish_coffee_ing' => 'İnce çekilmiş Arabica, su, isteğe bağlı şeker.',
            'club_desc' => 'Izgara tavuk, hindi füme, cheddar, marul ve domatesle üç katlı kulüp sandviç; patates kızartmasıyla.',
            'club_ing' => 'Tost ekmeği, ızgara tavuk, hindi füme, cheddar, marul, domates ve patates.',
            'cheesecake_desc' => 'Bisküvi tabanında kremalı fırın cheesecake; orman meyveli sosla.',
            'cheesecake_ing' => 'Krem peynir, yumurta, şeker, buğday bisküvisi ve orman meyveleri.',
            'menemen_desc' => 'Domates ve biberin sucuk ve yumurtayla ağır ateşte buluşması; sıcak ekmekle servis edilir.',
            'menemen_ing' => 'Domates, yeşil biber, sucuk, yumurta, tereyağı ve zeytinyağı.',
            'avocado_desc' => 'Ekşi mayalı ekmek üzerinde limonlu, susamlı avokado ezmesi.',
            'avocado_ing' => 'Ekşi mayalı ekmek, avokado, limon, zeytinyağı ve susam.',
            'croissant_desc' => 'Her sabah taze pişirilen, tel tel tereyağlı kruvasan.',
            'croissant_ing' => 'Buğday unu, tereyağı, süt ve yumurta.',
            'granola_desc' => 'Süzme yoğurt üzerinde ballı granola ve mevsim meyveleri.',
            'granola_ing' => 'Yulaf, yoğurt, bal, fındık ve mevsim meyveleri.',
            'lemonade_desc' => 'Taze sıkım limon, nane ve hafif şekerle; buzla servis edilir.',
            'lemonade_ing' => 'Limon, nane, şeker ve su.',
            'orange_juice_desc' => 'Taze sıkılmış portakal, başka hiçbir şey.',
            'orange_juice_ing' => 'Portakal.',
            'iced_tea_desc' => 'Soğuk demlenmiş siyah çay; şeftali ve limonla, hafif şekerli.',
            'iced_tea_ing' => 'Siyah çay, şeftali, limon ve şeker.',
            'milkshake_desc' => 'Krem şantili, yoğun kıvamlı çikolatalı milkshake.',
            'milkshake_ing' => 'Süt, soya lesitinli çikolata, vanilyalı dondurma ve krema.',
            'fries_desc' => 'Trüf yağlı, parmesan serpilmiş çıtır patates.',
            'fries_ing' => 'Patates, trüf yağı ve parmesan.',
            'hummus_desc' => 'Zeytinyağlı ve kırmızı biberli humus; sıcak pideyle.',
            'hummus_ing' => 'Nohut, tahin (susam), zeytinyağı ve buğday pidesi.',
            'onion_rings_desc' => 'İsli aioli soslu, çıtır soğan halkaları.',
            'onion_rings_ing' => 'Soğan, buğday unu, yumurta ve aioli sos.',
            'garlic_bread_desc' => 'Sarımsaklı tereyağı ve erimiş mozzarellalı kızarmış ciabatta.',
            'garlic_bread_ing' => 'Buğday ciabattası, sarımsak, tereyağı ve mozzarella.',
        ];
    }
}
