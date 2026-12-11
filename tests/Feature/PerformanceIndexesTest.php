<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PerformanceIndexesTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Garde les index des listes de commandes, des statistiques et des rapports de caisse.
     */
    public function test_orders_and_payments_have_their_performance_indexes(): void
    {
        $orderIndexes = array_column(Schema::getIndexes('orders'), 'columns');
        $paymentIndexes = array_column(Schema::getIndexes('payments'), 'columns');

        $this->assertContains(['statut', 'created_at'], $orderIndexes);
        $this->assertContains(['created_at'], $orderIndexes);
        $this->assertContains(['paid_at'], $paymentIndexes);
    }
}
