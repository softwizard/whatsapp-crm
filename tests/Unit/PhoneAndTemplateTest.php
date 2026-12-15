<?php

namespace Tests\Unit;

use App\Models\MessageTemplate;
use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class PhoneAndTemplateTest extends TestCase
{
    public function test_normalises_numbers_from_many_countries(): void
    {
        $this->assertSame(['e164' => '+923001234567', 'region' => 'PK'], Phone::parse('0300 1234567', 'PK'));
        $this->assertSame('+971501234567', Phone::parse('00971 50 123 4567')['e164']);
        $this->assertSame('+447700900123', Phone::parse('447700900123')['e164']); // WhatsApp id format
        $this->assertSame('GB', Phone::parse('+44 7700 900123')['region']);
        $this->assertNull(Phone::parse('12'));
        $this->assertNull(Phone::parse(''));
    }

    public function test_template_placeholders(): void
    {
        $t = new MessageTemplate(['body' => 'Hi {{1}}, invoice {{2}} is due. Thanks {{1}}.']);
        $this->assertSame(2, $t->bodyParamCount());
        $this->assertSame('Hi Ali, invoice INV-7 is due. Thanks Ali.', $t->render(['Ali', 'INV-7']));
    }
}
