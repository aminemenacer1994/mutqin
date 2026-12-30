<?php

namespace Tests\Unit;

use App\Services\Billing\StripeSubscriptionSync;
use App\Support\Billing\Catalogue;
use Tests\TestCase;

class CataloguePriceMappingTest extends TestCase
{
    public function test_all_nine_live_prices_are_mapped_by_exact_id(): void
    {
        $catalogue = app(Catalogue::class);
        $sync = app(StripeSubscriptionSync::class);

        $expected = [
            'price_1UkS0CGnjnR8GCMXpTTT8jqy' => ['premium_plus', 'premium_plus_yearly'],
            'price_1UkS0BGnjnR8GCMXaOcWCS45' => ['premium_plus', 'premium_plus_monthly'],
            'price_1UZslOGnjnR8GCMXZhXOb4X6' => [null, 'pro_lifetime'],
            'price_1UZslNGnjnR8GCMX8laCHfmS' => ['premium', 'premium_yearly'],
            'price_1UZsO6GnjnR8GCMXSV6BF8Ql' => ['premium', 'premium_monthly'],
            'price_1UY4m3GnjnR8GCMXVLwuQOx4' => ['premium_plus', 'legacy_premium_yearly'],
            'price_1UY4m2GnjnR8GCMXwdZmzBoU' => ['premium_plus', 'legacy_premium_monthly'],
            'price_1UY4m1GnjnR8GCMXeNk1veNH' => [null, 'pro_yearly'],
            'price_1UY4m0GnjnR8GCMXlzedCo7N' => [null, 'pro_monthly'],
        ];

        $this->assertSame(2, $catalogue->version());
        $this->assertCount(9, $expected);

        foreach ($expected as $priceId => [$plan, $legacyKey]) {
            $this->assertSame($plan, $catalogue->canonicalPlanForPrice($priceId), $priceId);
            $this->assertSame($legacyKey, $sync->planKeyForPrice($priceId), $priceId);
            $this->assertNotSame('Mutqin Pro monthly', $catalogue->canonicalPlanForPrice($priceId));
        }

        $this->assertNull($catalogue->canonicalPlanForPrice('Mutqin Pro monthly'));
        $this->assertNull($sync->planKeyForPrice('299'));
        $this->assertNotSame([], config('catalogue.prices.test'));
        $this->assertSame('premium', $catalogue->canonicalPlanForPrice('price_1UsBibKHwZ9fhmRp6VtMLyKK'));
        $this->assertSame('premium_plus', $catalogue->canonicalPlanForPrice('price_1UsBicKHwZ9fhmRpNuEKvimW'));
        $this->assertNull($catalogue->canonicalPlanForPrice('price_1Tfgi9KHwZ9fhmRpJo4NOuH6'));
        $this->assertNull($catalogue->canonicalPlanForPrice('price_1TfgjCKHwZ9fhmRpBH7jVtk9'));
        $this->assertSame('price_1UsBibKHwZ9fhmRp6VtMLyKK', config('billing.plans.premium_monthly.price_id'));
        $this->assertSame('price_1UsBicKHwZ9fhmRpZMO8yN9a', config('billing.plans.premium_plus_yearly.price_id'));
    }

    public function test_current_premium_ids_are_not_stolen_by_legacy_checkout_fallbacks(): void
    {
        $this->assertSame('price_1UY4m2GnjnR8GCMXwdZmzBoU', config('billing.plans.legacy_premium_monthly.price_id'));
        $this->assertSame('price_1UY4m3GnjnR8GCMXVLwuQOx4', config('billing.plans.legacy_premium_yearly.price_id'));
        $this->assertNotSame(
            config('billing.plans.premium_monthly.price_id'),
            config('billing.plans.legacy_premium_monthly.price_id'),
        );
    }
}
