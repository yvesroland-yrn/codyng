<?php

namespace Tests\Unit;

use App\Services\PhoneNormalizer;
use Tests\TestCase;

class PhoneNormalizerTest extends TestCase
{
    public function test_ivorian_formats_normalize_to_e164(): void
    {
        $n = new PhoneNormalizer;
        $this->assertSame('+2250707123456', $n->normalize('07 07 12 34 56'));
        $this->assertSame('+2250707123456', $n->normalize('+225 07-07-12-34-56'));
        $this->assertSame('+2250707123456', $n->normalize('002250707123456'));
        $this->assertSame('2250707123456', $n->forWhatsApp('0707123456'));
        $this->assertNull($n->normalize(''));
    }
}
