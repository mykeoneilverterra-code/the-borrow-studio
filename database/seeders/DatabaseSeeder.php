<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Dress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Occasion categories are starter suggestions; change them in the admin workflow later.
        foreach ([
            ['name' => 'Evening & Gala', 'slug' => 'evening-gala'],
            ['name' => 'Wedding Guest', 'slug' => 'wedding-guest'],
            ['name' => 'Graduation', 'slug' => 'graduation'],
            ['name' => 'Debut & Birthday', 'slug' => 'debut-birthday'],
        ] as $category) {
            Category::updateOrCreate(['slug' => $category['slug']], $category);
        }

        // Hide the 6 older stock-photo demo records, but do not delete them or rental history.
        Dress::whereIn('slug', [
            'noelle-satin-gown', 'solene-column-dress', 'celeste-evening-dress',
            'amara-occasion-dress', 'eloise-formal-dress', 'estelle-midnight-gown',
        ])->update(['is_active' => false]);

        // [dress name, size, color, occasion slug, exact local PNG filename]
        $studioDresses = [
            ['Bella', 'S-M', 'Beige', 'wedding-guest', 'bella-sm-beige-01.png'],
            ['Celeste', 'L', 'Black', 'evening-gala', 'celeste-l-black-01.png'],
            ['Celeste', 'L', 'Blue', 'evening-gala', 'celeste-l-blue-01.png'],
            ['Celeste', 'L', 'Cream', 'wedding-guest', 'celeste-l-cream-01.png'],
            ['Celeste', 'L', 'Pink', 'debut-birthday', 'celeste-l-pink-01.png'],
            ['Celeste', 'S-M', 'Beige', 'wedding-guest', 'celeste-sm-beige-01.png'],
            ['Celeste', 'XL', 'Cream', 'wedding-guest', 'celeste-xl-cream-01.png'],
            ['Celeste', 'XL', 'White', 'graduation', 'celeste-xl-white-01.png'],
            ['Dahlia', 'S-M', 'Cream', 'debut-birthday', 'dahlia-sm-cream-01.png'],
            ['Daphne', 'L', 'Black', 'evening-gala', 'daphne-l-black-01.png'],
            ['Daphne', 'L', 'Cream', 'wedding-guest', 'daphne-l-cream-01.png'],
            ['Eloise', 'S-M', 'Cream', 'wedding-guest', 'eloise-sm-cream-01.png'],
            ['Eloise', 'XL', 'Pink', 'debut-birthday', 'eloise-xl-pink-01.png'],
            ['Gabbie', 'L', 'Blue', 'graduation', 'gabbie-l-blue-01.png'],
            ['Gabbie', 'L', 'Cream', 'wedding-guest', 'gabbie-l-cream-01.png'],
            ['Gabbie', 'S-M', 'Blue', 'graduation', 'gabbie-sm-blue-01.png'],
            ['Gabbie', 'S-M', 'Cream', 'wedding-guest', 'gabbie-sm-cream-01.png'],
            ['Mariah', 'S-M', 'Pink', 'debut-birthday', 'mariah-sm-pink-01.png'],
            ['Phoebe', 'L', 'Blue', 'graduation', 'phoebe-l-blue-01.png'],
        ];

        foreach ($studioDresses as [$name, $size, $color, $occasion, $file]) {
            $slug = Str::slug($name.'-'.$size.'-'.$color);
            Dress::firstOrCreate(['slug' => $slug], [
                'category_id' => Category::where('slug', $occasion)->value('id'),
                'name' => $name.' — '.$color.' ('.$size.')',
                'size' => $size,
                'color' => $color,
                'description' => 'A dress from The Borrow Studio collection. See the photo for measurements; please confirm fit and rental terms before booking.',
                'image_url' => '/images/dresses/'.$file,
                // Match the published rental policy for newly seeded demo inventory.
                'rental_price' => config('borrow_terms.rental_fee', 500),
                'deposit' => config('borrow_terms.security_deposit', 1000),
                'is_active' => true,
                'is_featured' => true,
            ]);
        }
    }
}
