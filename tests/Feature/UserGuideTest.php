<?php

namespace Tests\Feature;

use Tests\TestCase;

class UserGuideTest extends TestCase
{
    public function test_user_guides_are_available_in_both_languages_without_signing_in(): void
    {
        $this->withoutVite();

        $this->get(route('help', 'en'))->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('Collect a monthly installment')
            ->assertSee('When you get stuck');

        $this->get(route('help', 'bn'))->assertOk()
            ->assertSee('<html lang="bn"', false)
            ->assertSee('মাসিক কিস্তি বা চাঁদা আদায়')
            ->assertSee('কোনো কাজে আটকে গেলে');

        $this->get('/help/fr')->assertNotFound();
    }
}
