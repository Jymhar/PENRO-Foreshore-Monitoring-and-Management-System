<?php

namespace Database\Seeders;

use App\Models\Municipality;
use Illuminate\Database\Seeder;

class MunicipalitySeeder extends Seeder
{
    /**
     * Seed the 19 Southern Leyte LGUs with reference points for the map.
     *
     * Coordinates are municipality/city reference points returned by
     * OpenStreetMap Nominatim for Southern Leyte, Philippines. They are used
     * only for map markers; no application or parcel coordinates are created.
     */
    public function run(): void
    {
        $municipalities = [
            ['name' => 'Anahawan', 'latitude' => 10.2737990, 'longitude' => 125.2577371],
            ['name' => 'Bontoc', 'latitude' => 10.3543900, 'longitude' => 124.9706062],
            ['name' => 'Hinunangan', 'latitude' => 10.3940404, 'longitude' => 125.2001942],
            ['name' => 'Hinundayan', 'latitude' => 10.3513466, 'longitude' => 125.2529731],
            ['name' => 'Libagon', 'latitude' => 10.2962647, 'longitude' => 125.0509042],
            ['name' => 'Liloan', 'latitude' => 10.1563177, 'longitude' => 125.1177940],
            ['name' => 'Limasawa', 'latitude' => 9.9251181, 'longitude' => 125.0740924],
            ['name' => 'Maasin City', 'latitude' => 10.1325061, 'longitude' => 124.8385147],
            ['name' => 'Macrohon', 'latitude' => 10.0766035, 'longitude' => 124.9400612],
            ['name' => 'Malitbog', 'latitude' => 10.1583357, 'longitude' => 125.0013069],
            ['name' => 'Padre Burgos', 'latitude' => 10.0307729, 'longitude' => 125.0167431],
            ['name' => 'Pintuyan', 'latitude' => 9.9445582, 'longitude' => 125.2483289],
            ['name' => 'Saint Bernard', 'latitude' => 10.2794927, 'longitude' => 125.1394863],
            ['name' => 'San Francisco', 'latitude' => 10.0563138, 'longitude' => 125.1580978],
            ['name' => 'San Juan', 'latitude' => 10.2629046, 'longitude' => 125.1729016],
            ['name' => 'San Ricardo', 'latitude' => 9.9139621, 'longitude' => 125.2764986],
            ['name' => 'Silago', 'latitude' => 10.5285405, 'longitude' => 125.1623205],
            ['name' => 'Sogod', 'latitude' => 10.3845880, 'longitude' => 124.9808027],
            ['name' => 'Tomas Oppus', 'latitude' => 10.3050067, 'longitude' => 124.9795399],
        ];

        foreach ($municipalities as $municipality) {
            Municipality::query()->updateOrCreate(
                ['name' => $municipality['name']],
                [
                    'latitude' => $municipality['latitude'],
                    'longitude' => $municipality['longitude'],
                ],
            );
        }
    }
}
