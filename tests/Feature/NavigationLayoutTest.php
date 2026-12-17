<?php

namespace Tests\Feature;

use Tests\TestCase;

class NavigationLayoutTest extends TestCase
{
    public function test_guest_drawer_shows_guest_actions_and_shopping_bag_only(): void
    {
        $drawer = $this->drawerHtml();

        $this->assertStringContainsString('Sign in', $drawer);
        $this->assertStringContainsString('Create account', $drawer);
        $this->assertStringContainsString('Shopping bag', $drawer);
        $this->assertStringNotContainsString('Notifications', $drawer);
        $this->assertStringNotContainsString('Seller workspace', $drawer);
        $this->assertStringNotContainsString('Admin dashboard', $drawer);
        $this->assertStringNotContainsString('Log out', $drawer);
    }

    public function test_customer_drawer_links_to_orders_and_hides_staff_navigation(): void
    {
        $this->withSession([
            'supabase' => [
                'user' => ['id' => 'buyer-1', 'email' => 'buyer@example.test'],
                'profile' => ['role' => 'customer', 'full_name' => 'Buyer'],
            ],
            'notification_unread_count' => 4,
        ]);
        $drawer = $this->drawerHtml();

        $this->assertStringContainsString('Notifications', $drawer);
        $this->assertStringContainsString('class="mobile-drawer-count" data-notification-drawer-count', $drawer);
        $this->assertStringContainsString('>4</b>', $drawer);
        $this->assertStringContainsString('My account', $drawer);
        $this->assertStringContainsString('My orders', $drawer);
        $this->assertStringContainsString(route('account').'#orders', $drawer);
        $this->assertStringContainsString('Shopping bag', $drawer);
        $this->assertStringContainsString('Sell on Veyora', $drawer);
        $this->assertStringNotContainsString('Seller workspace', $drawer);
        $this->assertStringNotContainsString('Admin dashboard', $drawer);
    }

    public function test_seller_and_admin_drawers_only_show_their_own_workspace(): void
    {
        $this->withSession([
            'supabase' => [
                'user' => ['id' => 'seller-1', 'email' => 'seller@example.test'],
                'profile' => ['role' => 'supplier', 'full_name' => 'Seller'],
            ],
        ]);
        $sellerDrawer = $this->drawerHtml();
        $this->assertStringContainsString('Seller workspace', $sellerDrawer);
        $this->assertStringNotContainsString('Admin dashboard', $sellerDrawer);
        $this->assertStringNotContainsString('Sell on Veyora', $sellerDrawer);

        $this->withSession([
            'supabase' => [
                'user' => ['id' => 'admin-1', 'email' => 'admin@example.test'],
                'profile' => ['role' => 'admin', 'full_name' => 'Admin'],
            ],
        ]);
        $adminDrawer = $this->drawerHtml();
        $this->assertStringContainsString('Admin dashboard', $adminDrawer);
        $this->assertStringNotContainsString('Seller workspace', $adminDrawer);
        $this->assertStringNotContainsString('Sell on Veyora', $adminDrawer);
    }

    public function test_header_cart_quantity_sums_session_item_quantities(): void
    {
        $content = $this->withSession([
            'cart' => [
                'first' => ['image_url'=>null, 'slug'=>'first-item', 'name'=>'First item', 'currency'=>'NGN', 'price'=>10, 'quantity'=>2],
                'second' => ['image_url'=>null, 'slug'=>'second-item', 'name'=>'Second item', 'currency'=>'NGN', 'price'=>20, 'quantity'=>3],
            ],
        ])->get('/cart')->assertOk()->getContent();

        $this->assertStringContainsString('<span>Bag</span><b>5</b>', $content);
    }

    public function test_authenticated_desktop_and_mobile_headers_expose_the_notification_dropdown(): void
    {
        $content = $this->withSession([
            'supabase' => [
                'user' => ['id' => 'buyer-1', 'email' => 'buyer@example.test'],
                'profile' => ['role' => 'customer'],
            ],
            'notification_unread_count' => 4,
        ])->get('/cart')->assertOk()->getContent();

        $this->assertSame(2, substr_count($content, 'data-notification-menu'));
        $this->assertSame(2, substr_count($content, 'data-notification-count'));
        $this->assertStringContainsString('4 unread notifications', $content);
        $this->assertStringContainsString('class="mobile-header-actions"', $content);
    }

    private function drawerHtml(): string
    {
        $content = $this->get('/cart')->assertOk()->getContent();
        $this->assertSame(1, preg_match('/<aside class="mobile-drawer".*?<\/aside>/s', $content, $matches));

        return $matches[0];
    }
}
