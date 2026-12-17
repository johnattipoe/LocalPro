<?php

namespace Database\Seeders;

use App\Models\ServiceCategory;
use Illuminate\Database\Seeder;

class ServiceCategorySeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            ['Plumber', 'plumber', 'Pipes, taps and drains', 'water'], ['Electrician', 'electrician', 'Wiring, lights and repairs', 'bolt'],
            ['Carpenter', 'carpenter', 'Furniture and woodwork', 'hammer'], ['Mechanic', 'mechanic', 'Car care and repairs', 'wrench'],
            ['Painter', 'painter', 'Fresh walls and finishes', 'brush'], ['Phone technician', 'phone-technician', 'Phone repairs and screens', 'phone'],
            ['AC technician', 'ac-technician', 'Cooling and air conditioning', 'snowflake'], ['Cleaning service', 'cleaning-service', 'Home and office cleaning', 'sparkles'],
            ['Barber', 'barber', 'Cuts and grooming', 'scissors'], ['Tailor', 'tailor', 'Alterations and custom wear', 'needle'],
            ['Photographer', 'photographer', 'Events and portraits', 'camera'],
            ['Appliance Repair (Fridge, TV, Washing Machine)', 'appliance-repair', 'Repair for household appliances and electronics', 'wrench'],
            ['Auto Electrician', 'auto-electrician', 'Vehicle electrical diagnostics and repairs', 'bolt'],
            ['Borehole & Water Tank Installer', 'borehole-water-tank-installer', 'Borehole, pump and water tank installation', 'water'],
            ['Caterer & Cooking Service', 'caterer-cooking-service', 'Food preparation and catering for events', 'sparkles'],
            ['CCTV & Security Installer', 'cctv-security-installer', 'CCTV, alarms and security system installation', 'tool'],
            ['Delivery & Dispatch Rider', 'delivery-dispatch-rider', 'Local delivery and dispatch services', 'tool'],
            ['Event Planner & Decorator', 'event-planner-decorator', 'Event coordination and venue decoration', 'sparkles'],
            ['Fumigation & Pest Control', 'fumigation-pest-control', 'Pest inspection and control services', 'tool'],
            ['Gardener & Landscaper', 'gardener-landscaper', 'Garden maintenance and landscape services', 'tool'],
            ['Generator Repair & Maintenance', 'generator-repair-maintenance', 'Generator servicing and repairs', 'wrench'],
            ['Glazier & Aluminum Fabricator', 'glazier-aluminum-fabricator', 'Glass, windows and aluminum fabrication', 'tool'],
            ['Hairdresser & Braider', 'hairdresser-braider', 'Hair styling, braiding and care', 'scissors'],
            ['Laundry & Dry Cleaning', 'laundry-dry-cleaning', 'Laundry, ironing and dry cleaning', 'sparkles'],
            ['Makeup Artist & Beauty', 'makeup-artist-beauty', 'Makeup and beauty services', 'sparkles'],
            ['Mason & Bricklayer', 'mason-bricklayer', 'Masonry, blockwork and bricklaying', 'hammer'],
            ['Moving & Relocation Service', 'moving-relocation-service', 'Household and office moving services', 'tool'],
            ['POP Ceiling Installer', 'pop-ceiling-installer', 'POP ceiling design and installation', 'tool'],
            ['Roofer & Roofing Specialist', 'roofer-roofing-specialist', 'Roof installation, repair and maintenance', 'hammer'],
            ['Solar & Inverter Installer', 'solar-inverter-installer', 'Solar panel and inverter installation', 'bolt'],
            ['Tiler & Tile Installer', 'tiler-tile-installer', 'Floor and wall tile installation', 'tool'],
            ['Welder & Metal Fabricator', 'welder-metal-fabricator', 'Metal welding and fabrication', 'tool'],
        ];
        usort($categories, static fn (array $a, array $b): int => strcmp($a[0], $b[0]));

        foreach ($categories as $index => [$name, $slug, $description, $icon]) {
            ServiceCategory::updateOrCreate(['slug' => $slug], ['name' => $name, 'description' => $description, 'icon' => $icon, 'sort_order' => $index + 1, 'is_active' => true]);
        }
    }
}
