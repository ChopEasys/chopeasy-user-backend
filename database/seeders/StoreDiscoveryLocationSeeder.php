<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StoreDiscoveryLocationSeeder extends Seeder
{
    public function run(): void
    {
        $locations = [
            // Ikorodu Central
            ['Ikorodu Central', 'Ikorodu Garage', 'landmark', 'Ikorodu Roundabout, Garage', 6.6190, 3.5060, true],
            ['Ikorodu Central', 'Benson', 'neighbourhood', 'Benson Bus Stop, near Benson', 6.6225, 3.4993, true],
            ['Ikorodu Central', 'Ita-Elewa', 'neighbourhood', 'Ita Elewa', 6.6160, 3.5110, true],
            ['Ikorodu Central', 'Ojubode', 'neighbourhood', 'Ojubode Junction', 6.6170, 3.5050, true],
            ['Ikorodu Central', 'Sabo', 'neighbourhood', 'Sabo Market', 6.6150, 3.5050, true],
            ['Ikorodu Central', 'Ikorodu Oga Statue', 'landmark', 'Oga Statue', 6.6190, 3.5060, false],
            ['Ikorodu Central', 'Ayangburen Palace', 'landmark', "Oba's Palace", 6.6180, 3.5100, false],
            ['Ikorodu Central', 'Ikorodu Town Hall', 'landmark', 'Town Hall, Ita-Elewa', 6.6160, 3.5110, false],
            ['Ikorodu Central', 'Sabo Market', 'landmark', 'Sabo', 6.6150, 3.5050, false],
            ['Ikorodu Central', 'Ita-Elewa Market', 'landmark', 'Ita-Elewa', 6.6160, 3.5110, false],
            ['Ikorodu Central', 'Ikorodu General Hospital', 'landmark', 'General Hospital', 6.6200, 3.5180, false],
            ['Ikorodu Central', 'Ikorodu BRT Terminal', 'landmark', 'BRT Terminal, Bus Terminal', 6.6220, 3.5000, false],
            ['Ikorodu Central', 'Oriwu Central Mosque', 'landmark', 'Oriwu Mosque, Garage', 6.6190, 3.5060, false],
            ['Ikorodu Central', 'Ikorodu Central Mosque', 'landmark', 'Central Mosque', 6.6180, 3.5070, false],
            // Ikorodu West
            ['Ikorodu West', 'Agric', 'neighbourhood', 'Agric Bus Stop', 6.6050, 3.5100, true],
            ['Ikorodu West', 'Ogolonto', 'neighbourhood', 'Ogolonto Bus Stop', 6.6070, 3.5150, false],
            ['Ikorodu West', 'Owutu', 'neighbourhood', 'Owutu Junction', 6.6100, 3.5320, false],
            ['Ikorodu West', 'Ebute', 'neighbourhood', 'Ebute Waterfront', 6.6150, 3.4920, true],
            ['Ikorodu West', 'Ipakodo', 'neighbourhood', 'Ferry Terminal', 6.5950, 3.5050, true],
            ['Ikorodu West', 'Majidun', 'neighbourhood', 'Majidun Bus Stop', 6.5830, 3.4790, false],
            ['Ikorodu West', 'Owode', 'neighbourhood', 'Owode Bus Stop', 6.6000, 3.5200, false],
            ['Ikorodu West', 'Ikorodu Ferry Terminal', 'landmark', 'Ferry Terminal, Ebute, Ipakodo', 6.5950, 3.5050, false],
            ['Ikorodu West', 'Ikorodu Recreational Park', 'landmark', 'Recreational Park, Ipakodo', 6.5950, 3.5050, false],
            // Ikorodu North
            ['Ikorodu North', 'Odogunyan', 'neighbourhood', 'Odogunyan Bus Stop', 6.6573, 3.5107, true],
            ['Ikorodu North', 'Agbede', 'neighbourhood', 'Agbede Bus Stop', 6.6380, 3.5140, false],
            ['Ikorodu North', 'Maya', 'neighbourhood', 'Maya Junction', 6.6730, 3.5220, false],
            ['Ikorodu North', 'Adamo', 'neighbourhood', 'Adamo Bus Stop', 6.6810, 3.5380, false],
            ['Ikorodu North', 'Itamaga', 'neighbourhood', 'Itamaga Bus Stop', 6.6420, 3.5410, true],
            ['Ikorodu North', 'LASUSTECH', 'landmark', 'Lagos State University of Science and Technology, LASPOTECH, Itokin Road', 6.6410, 3.5400, false],
            ['Ikorodu North', 'Dream Park and Gardens', 'landmark', 'Dream Park, Itamaga', 6.6420, 3.5410, false],
            ['Ikorodu North', 'Eyita', 'neighbourhood', 'Eyita Junction', 6.6300, 3.5270, false],
            ['Ikorodu North', 'Isawo', 'neighbourhood', 'Isawo Road', 6.6090, 3.5560, false],
            ['Ikorodu North', 'Parafa', 'neighbourhood', 'Parafa Bus Stop', 6.6500, 3.5350, false],
            ['Ikorodu North', 'Itokin Road', 'neighbourhood', 'Itokin Road, LASUSTECH', 6.6410, 3.5400, false],
            // Igbogbo-Baiyeku
            ['Igbogbo-Baiyeku', 'Igbogbo', 'neighbourhood', 'Igbogbo Town', 6.5910, 3.5180, true],
            ['Igbogbo-Baiyeku', 'Bayeku', 'neighbourhood', 'Bayeku Waterfront', 6.5569, 3.5438, false],
            ['Igbogbo-Baiyeku', 'Ibeshe', 'neighbourhood', 'Ibeshe Waterfront', 6.5650, 3.5050, false],
            ['Igbogbo-Baiyeku', 'Igbogbo Stadium', 'landmark', 'Stadium, Igbogbo', 6.5910, 3.5180, false],
            // Ijede
            ['Ijede', 'Ijede', 'neighbourhood', 'Ijede Town', 6.5630, 3.5980, true],
            ['Ijede', 'Oke-Eletu', 'neighbourhood', 'Oke Eletu', 6.5850, 3.6000, false],
            // Imota
            ['Imota', 'Imota', 'neighbourhood', 'Imota Market', 6.6639, 3.6700, true],
            ['Imota', 'Isiu', 'neighbourhood', 'Isiu Town', 6.6440, 3.6420, false],
            ['Imota', 'Gberigbe', 'neighbourhood', 'Gberigbe Town', 6.6500, 3.6210, false],
            ['Imota', 'Imota Market', 'landmark', 'Imota', 6.6639, 3.6700, false],
            // Popular Lagos discovery locations. Vendors can be added here as coverage expands.
            // ['Ikeja', 'Ikeja City Mall', 'landmark', 'Ikeja Mall, Alausa', 6.6018, 3.3513, true],
            // ['Ikeja', 'Computer Village', 'landmark', 'Otigba, Ikeja', 6.5952, 3.3420, true],
            // ['Kosofe', 'Maryland', 'neighbourhood', 'Maryland Mall, Maryland Lagos', 6.5741, 3.3674, true],
            // ['Lagos Mainland', 'Yaba', 'neighbourhood', 'Yaba, Sabo Yaba', 6.5156, 3.3860, true],
        ];

        foreach ($locations as [$ward, $name, $type, $aliases, $latitude, $longitude, $featured]) {
            $lga = in_array($ward, ['Ikorodu Central', 'Ikorodu West', 'Ikorodu North', 'Igbogbo-Baiyeku', 'Ijede', 'Imota'], true)
                ? 'Ikorodu'
                : $ward;
            DB::table('store_discovery_locations')->updateOrInsert(
                ['state' => 'Lagos', 'lga' => $lga, 'name' => $name],
                [
                    'ward' => $ward,
                    'type' => $type,
                    'aliases' => $aliases,
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'is_featured' => $featured,
                    'is_active' => true,
                    'sort_order' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }
    }
}
