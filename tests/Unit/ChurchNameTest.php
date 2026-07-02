<?php

namespace Tests\Unit;

use App\Models\Church;
use Tests\TestCase;

class ChurchNameTest extends TestCase
{
    public function test_display_name_remains_full_name_with_location(): void
    {
        $church = new Church([
            'name' => 'First Baptist Church',
            'address_city' => 'Chattanooga',
            'address_state' => 'TN',
        ]);

        $this->assertSame('First Baptist Church (Chattanooga, TN)', $church->display_name);
    }

    public function test_shortened_name_abbreviates_common_baptist_suffixes_with_location(): void
    {
        $this->assertSame('First BC (Chattanooga, TN)', (new Church([
            'name' => 'First Baptist Church',
            'address_city' => 'Chattanooga',
            'address_state' => 'TN',
        ]))->shortened_name);

        $this->assertSame('Faith BT (Powell, TN)', (new Church([
            'name' => 'Faith Baptist Temple',
            'address_city' => 'Powell',
            'address_state' => 'TN',
        ]))->shortened_name);

        $this->assertSame('Grace BT (Akron, OH)', (new Church([
            'name' => 'Grace Baptist Tabernacle',
            'address_city' => 'Akron',
            'address_state' => 'OH',
        ]))->shortened_name);
    }

    public function test_shortened_name_leaves_other_names_alone(): void
    {
        $church = new Church([
            'name' => 'Calvary Chapel',
            'address_city' => 'Myrtle Beach',
            'address_state' => 'SC',
        ]);

        $this->assertSame('Calvary Chapel (Myrtle Beach, SC)', $church->shortened_name);
    }

    public function test_abbreviation_uses_initials_with_location(): void
    {
        $this->assertSame('MBC (Shelby, NC)', (new Church([
            'name' => 'Maranatha Baptist Church',
            'address_city' => 'Shelby',
            'address_state' => 'NC',
        ]))->abbreviation);

        $this->assertSame('NBBC (Elizabethton, TN)', (new Church([
            'name' => 'North Bible Baptist Church',
            'address_city' => 'Elizabethton',
            'address_state' => 'TN',
        ]))->abbreviation);

        $this->assertSame('IBC', (new Church([
            'name' => 'Independent Baptist Church',
        ]))->abbreviation);
    }
}
