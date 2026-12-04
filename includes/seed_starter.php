<?php
/**
 * Starter Catalog & Settings Seeder (Writes directly to MySQL)
 * Called only during initial setup when requested.
 */

declare(strict_types=1);

function seed_starter_data(PDO $pdo, int $adminUserId): void
{
    // 1. Default Settings
    $defaultSettings = [
        ['site_name', 'Roast & Reserve', 'general'],
        ['site_tagline', 'Small-Batch Artisan Coffee & Brewing Gear', 'general'],
        ['site_email', 'hello@roastandreserve.local', 'general'],
        ['site_phone', '+1 (555) 234-8910', 'general'],
        ['site_address', '742 Roastery Lane, Artisan Quarter, Seattle, WA 98101', 'general'],
        ['currency_code', 'USD', 'general'],
        ['currency_symbol', '$', 'general'],
        ['low_stock_threshold', '10', 'general'],
        ['shipping_flat_rate', '6.99', 'shipping'],
        ['free_shipping_threshold', '60.00', 'shipping'],
        ['tax_rate', '8.5', 'tax'],
        ['tax_label', 'Sales Tax', 'tax'],
        ['enable_cod', '1', 'payment'],
        ['enable_upi', '1', 'payment'],
        ['upi_id', 'roastandreserve@upi', 'payment'],
        ['upi_instructions', 'Pay via any UPI app (GPay, PhonePe, Paytm) or bank transfer and enter your 12-digit UTR / Reference ID.', 'payment'],
        ['enable_stripe', '0', 'payment'],
        ['stripe_publishable_key', '', 'payment'],
        ['stripe_secret_key', '', 'payment'],
        ['enable_razorpay', '0', 'payment'],
        ['razorpay_key_id', '', 'payment'],
        ['razorpay_key_secret', '', 'payment'],
        ['mail_from_name', 'Roast & Reserve', 'email'],
        ['mail_from_email', 'no-reply@roastandreserve.local', 'email'],
        ['enable_php_mail', '0', 'email'],
        ['otp_sandbox_mode', '0', 'email'],
        ['enable_twofactor', '0', 'email'],
        ['twofactor_api_key', '', 'email'],
        ['twofactor_template', 'OTP1', 'email'],
        ['enable_smtp', '0', 'email'],
        ['smtp_host', 'smtp-relay.brevo.com', 'email'],
        ['smtp_port', '587', 'email'],
        ['smtp_encryption', 'tls', 'email'],
        ['smtp_username', '', 'email'],
        ['smtp_password', '', 'email'],
        ['email_otp_api_key', '', 'email'],
        ['emailjs_service_id', '', 'email'],
        ['emailjs_template_id', '', 'email'],
        ['emailjs_private_key', '', 'email'],
        ['twilio_sid', '', 'email'],
        ['twilio_token', '', 'email'],
        ['twilio_from', '', 'email'],
        ['admin_invite_code', '', 'general'],
    ];

    $sStmt = $pdo->prepare(
        'INSERT IGNORE INTO settings (setting_key, setting_value, setting_group) VALUES (?, ?, ?)'
    );
    foreach ($defaultSettings as $s) {
        $sStmt->execute($s);
    }

    // 2. Check if categories already exist
    if ((int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn() > 0) {
        return;
    }

    $categories = [
        ['Single-Origin Beans', 'single-origin-beans', 'Hand-selected specialty coffee beans sourced directly from micro-lot farms.', 'uploads/categories/single-origin.svg', 1],
        ['Signature Espresso Blends', 'signature-espresso-blends', 'Balanced, rich roasts crafted for espresso machines and moka pots.', 'uploads/categories/espresso.svg', 2],
        ['Cold Brew & Iced', 'cold-brew-iced', 'Coarse-ground blends and concentrates engineered for smooth cold extraction.', 'uploads/categories/cold-brew.svg', 3],
        ['Brewing Equipment', 'brewing-equipment', 'Precision pour-over drippers, gooseneck kettles, grinders, and presses.', 'uploads/categories/equipment.svg', 4],
        ['Artisan Merch & Mugs', 'artisan-merch-mugs', 'Hand-glazed ceramic mugs, double-wall glassware, and storage canisters.', 'uploads/categories/merch.svg', 5],
    ];

    $catIds = [];
    $cStmt = $pdo->prepare('INSERT INTO categories (name, slug, description, image, sort_order) VALUES (?, ?, ?, ?, ?)');
    foreach ($categories as $cat) {
        $cStmt->execute($cat);
        $catIds[$cat[1]] = (int)$pdo->lastInsertId();
    }

    // 3. Starter Coffee & Gear Products
    $products = [
        [
            'cat' => 'single-origin-beans',
            'name' => 'Ethiopian Yirgacheffe Washed',
            'slug' => 'ethiopian-yirgacheffe-washed',
            'sku' => 'RR-SO-001',
            'short' => 'Bright floral aroma with notes of bergamot, jasmine, and sweet peach.',
            'desc' => "Grown at 2,000 meters in the Gedeb district of Yirgacheffe, this washed heirloom lot delivers vibrant clarity, honeyed sweetness, and a silky tea-like finish. Ideal for V60, Chemex, and AeroPress.",
            'roast' => 'Light-Medium',
            'origin' => 'Yirgacheffe, Ethiopia',
            'weight' => '340g (12 oz)',
            'price' => 21.50,
            'discount' => 18.95,
            'featured' => 1,
            'stock' => 45,
            'img' => 'uploads/products/ethiopian-yirgacheffe.jpg',
        ],
        [
            'cat' => 'single-origin-beans',
            'name' => 'Colombian Huila Supremo',
            'slug' => 'colombian-huila-supremo',
            'sku' => 'RR-SO-002',
            'short' => 'Caramel sweetness, roasted hazelnut, and crisp red apple acidity.',
            'desc' => "Harvested by smallholder growers in San Agustín, Huila. Roasted medium to highlight rich milk-chocolate body balanced with bright orchard fruit.",
            'roast' => 'Medium',
            'origin' => 'Huila, Colombia',
            'weight' => '340g (12 oz)',
            'price' => 19.50,
            'discount' => null,
            'featured' => 1,
            'stock' => 60,
            'img' => 'uploads/products/colombian-huila.jpg',
        ],
        [
            'cat' => 'signature-espresso-blends',
            'name' => 'Velvet Crema House Espresso',
            'slug' => 'velvet-crema-house-espresso',
            'sku' => 'RR-ES-001',
            'short' => 'Syrupy dark chocolate, toasted almond, and thick golden crema.',
            'desc' => "Our flagship café espresso blend pairing natural-process Brazil with washed Guatemala. Designed to cut cleanly through steamed milk or shine as a straight double shot.",
            'roast' => 'Medium-Dark',
            'origin' => 'Brazil & Guatemala',
            'weight' => '500g (17.6 oz)',
            'price' => 24.00,
            'discount' => 21.00,
            'featured' => 1,
            'stock' => 38,
            'img' => 'uploads/products/velvet-espresso.jpg',
        ],
        [
            'cat' => 'signature-espresso-blends',
            'name' => 'Midnight Roast Dark Blend',
            'slug' => 'midnight-roast-dark-blend',
            'sku' => 'RR-ES-002',
            'short' => 'Bold bittersweet cacao, smoky molasses, and lingering spice.',
            'desc' => "Slow-roasted for deep caramelized richness with low acidity. Built for French press, moka pot, and fans of classic dark-roast intensity.",
            'roast' => 'Dark',
            'origin' => 'Sumatra & Nicaragua',
            'weight' => '340g (12 oz)',
            'price' => 18.50,
            'discount' => null,
            'featured' => 0,
            'stock' => 28,
            'img' => 'uploads/products/midnight-roast.jpg',
        ],
        [
            'cat' => 'cold-brew-iced',
            'name' => 'Kyoto Reserve Cold Brew Coarse',
            'slug' => 'kyoto-reserve-cold-brew-coarse',
            'sku' => 'RR-CB-001',
            'short' => 'Smooth cocoa nibs, brown sugar, and zero bitterness over ice.',
            'desc' => "Specially roasted and stone-ground coarse for 16-hour cold steeping. Yields a clean, naturally sweet concentrate ready for tonic, oat milk, or ice.",
            'roast' => 'Medium',
            'origin' => 'Costa Rica & Peru',
            'weight' => '454g (1 lb)',
            'price' => 22.00,
            'discount' => 19.50,
            'featured' => 1,
            'stock' => 32,
            'img' => 'uploads/products/kyoto-coldbrew.jpg',
        ],
        [
            'cat' => 'brewing-equipment',
            'name' => 'Precision Copper Pour-Over Kettle',
            'slug' => 'precision-copper-pour-over-kettle',
            'sku' => 'RR-EQ-001',
            'short' => '900ml gooseneck kettle with built-in thermometer and flow control.',
            'desc' => "Crafted from 304 stainless steel with a brushed copper finish. Engineered for steady, laminar pour-over extraction on induction, gas, or electric ranges.",
            'roast' => 'N/A',
            'origin' => 'Artisan Gear',
            'weight' => '900ml',
            'price' => 68.00,
            'discount' => 59.00,
            'featured' => 1,
            'stock' => 14,
            'img' => 'uploads/products/copper-kettle.jpg',
        ],
        [
            'cat' => 'brewing-equipment',
            'name' => 'Conical Burr Hand Grinder Pro',
            'slug' => 'conical-burr-hand-grinder-pro',
            'sku' => 'RR-EQ-002',
            'short' => 'CNC stainless steel burrs with 36-click stepped grind dial.',
            'desc' => "Dual-bearing shaft alignment guarantees uniform particle distribution from fine espresso to coarse French press without heat buildup.",
            'roast' => 'N/A',
            'origin' => 'Artisan Gear',
            'weight' => '620g',
            'price' => 79.00,
            'discount' => null,
            'featured' => 0,
            'stock' => 8,
            'img' => 'uploads/products/burr-grinder.jpg',
        ],
        [
            'cat' => 'artisan-merch-mugs',
            'name' => 'Stoneware Latte Mug Set (2-Pack)',
            'slug' => 'stoneware-latte-mug-set',
            'sku' => 'RR-MR-001',
            'short' => 'Kiln-fired 10oz ceramic mugs with speckled matte espresso glaze.',
            'desc' => "Thick-walled stoneware retains heat while staying comfortable in hand. Dishwasher and microwave safe.",
            'roast' => 'N/A',
            'origin' => 'Studio Ceramic',
            'weight' => '2 x 300ml',
            'price' => 36.00,
            'discount' => 31.00,
            'featured' => 1,
            'stock' => 25,
            'img' => 'uploads/products/stoneware-mugs.jpg',
        ],
    ];

    $pStmt = $pdo->prepare(
        'INSERT INTO products (category_id, name, slug, sku, short_description, description, roast_level, origin, weight, price, discount_price, is_featured, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $imgStmt = $pdo->prepare('INSERT INTO product_images (product_id, image_path, alt_text, is_primary, sort_order) VALUES (?, ?, ?, 1, 0)');
    $invStmt = $pdo->prepare('INSERT INTO inventory (product_id, quantity, low_stock_threshold) VALUES (?, ?, 10)');
    $txStmt = $pdo->prepare(
        "INSERT INTO inventory_transactions (product_id, user_id, change_amount, quantity_before, quantity_after, transaction_type, reason)
         VALUES (?, ?, ?, 0, ?, 'initial', 'Initial starter inventory')"
    );

    foreach ($products as $p) {
        $pStmt->execute([
            $catIds[$p['cat']] ?? null,
            $p['name'],
            $p['slug'],
            $p['sku'],
            $p['short'],
            $p['desc'],
            $p['roast'],
            $p['origin'],
            $p['weight'],
            $p['price'],
            $p['discount'],
            $p['featured'],
        ]);
        $pid = (int)$pdo->lastInsertId();
        $imgStmt->execute([$pid, $p['img'], $p['name']]);
        $invStmt->execute([$pid, $p['stock']]);
        $txStmt->execute([$pid, $adminUserId, $p['stock'], $p['stock']]);
    }

    // 4. Starter Coupons
    $pdo->prepare(
        "INSERT IGNORE INTO coupons (code, description, discount_type, discount_value, min_order_amount, max_discount_amount, usage_limit, is_active)
         VALUES
         ('WELCOME15', '15% off your first specialty coffee order', 'percentage', 15.00, 20.00, 25.00, 500, 1),
         ('ROAST10', '$10 off orders over $50', 'fixed', 10.00, 50.00, NULL, 250, 1)"
    )->execute();
}
