<?php
/**
 * Cozy Multi-Language Generic Cross-Industry Translation Dictionary
 * Languages: en (default), es (Spanish), zh (Simplified Chinese)
 *
 * Contains ONLY cross-industry WordPress / WooCommerce UI strings, standard
 * storefront page titles, and generic attribute labels. Store-specific copy,
 * product descriptions, and commercial promises belong in post meta,
 * theme/plugin `cozy_ml_registered_phrases` filters, or Settings -> 多语言翻译.
 */

if (!defined('ABSPATH')) {
    exit;
}

function cindynow_ml_get_translations() {
    static $data = null;
    if ($data !== null) {
        return $data;
    }

    $data = array(
        // ============================================================
        // 1. PRODUCT TRANSLATIONS (intentionally empty; use _cindy_ml_* post meta)
        // ============================================================
        'products' => array(),

        // ============================================================
        // 2. CATEGORY TRANSLATIONS (intentionally empty; use term meta or custom phrases)
        // ============================================================
        'categories' => array(),

        // ============================================================
        // 3. GENERIC ATTRIBUTE LABELS
        // ============================================================
        'attributes' => array(
            'Size'     => array('es' => 'Tamaño', 'zh' => '尺寸'),
            'Color'    => array('es' => 'Color', 'zh' => '颜色'),
            'Colour'   => array('es' => 'Color', 'zh' => '颜色'),
            'Material' => array('es' => 'Material', 'zh' => '材质'),
            'Style'    => array('es' => 'Estilo', 'zh' => '款式'),
            'Design'   => array('es' => 'Diseño', 'zh' => '款式'),
        ),

        // ============================================================
        // 4. STANDARD PAGE TITLES ONLY (keyed by post_name / slug)
        // ============================================================
        'pages' => array(
            'about' => array(
                'es' => array('title' => 'Sobre Nosotros'),
                'zh' => array('title' => '关于我们'),
            ),
            'contact' => array(
                'es' => array('title' => 'Contáctanos'),
                'zh' => array('title' => '联系我们'),
            ),
            'refund_returns' => array(
                'es' => array('title' => 'Envíos y Devoluciones'),
                'zh' => array('title' => '配送与退换货政策'),
            ),
            'privacy-policy' => array(
                'es' => array('title' => 'Política de Privacidad'),
                'zh' => array('title' => '隐私政策'),
            ),
            'shop' => array(
                'es' => array('title' => 'Tienda'),
                'zh' => array('title' => '全部商品'),
            ),
            'cart' => array(
                'es' => array('title' => 'Carrito'),
                'zh' => array('title' => '购物车'),
            ),
            'checkout' => array(
                'es' => array('title' => 'Finalizar compra'),
                'zh' => array('title' => '结账'),
            ),
            'my-account' => array(
                'es' => array('title' => 'Mi cuenta'),
                'zh' => array('title' => '我的账户'),
            ),
        ),

        // ============================================================
        // 5. GENERIC WORDPRESS / WOOCOMMERCE UI & NAVIGATION STRINGS
        // ============================================================
        'strings' => array(
            'es' => array(
                '>Home<' => '>Inicio<',
                '>Shop<' => '>Tienda<',
                '>Cart<' => '>Carrito<',
                '>Checkout<' => '>Finalizar compra<',
                '>My account<' => '>Mi cuenta<',
                '>My Account<' => '>Mi cuenta<',
                '>About<' => '>Nosotros<',
                '>About Us<' => '>Sobre Nosotros<',
                '>Contact<' => '>Contacto<',
                '>Contact Us<' => '>Contáctanos<',
                '>All Products<' => '>Todos los productos<',
                '>Shipping &amp; Returns<' => '>Envíos y Devoluciones<',
                '>Shipping & Returns<' => '>Envíos y Devoluciones<',
                '>Privacy Policy<' => '>Política de Privacidad<',
                '>Terms and Conditions<' => '>Términos y Condiciones<',
                '>View Cart<' => '>Ver Carrito<',
                '>View Product<' => '>Ver Producto<',
                '>Customer Care<' => '>Atención al Cliente<',
                '>Back to Home<' => '>Volver al Inicio<',
                '>Search<' => '>Buscar<',
                'Search products...' => 'Buscar productos...',
                'Search the store...' => 'Buscar en la tienda...',
                'Category:' => 'Categoría:',
                'Categories:' => 'Categorías:',
                'Tag:' => 'Etiqueta:',
                'Tags:' => 'Etiquetas:',
                'Journal &amp; Stories' => 'Diario e Historias',
                'No posts yet' => 'Aún no hay publicaciones',
                'New stories and guides will appear here once published.' => 'Las nuevas historias y guías aparecerán aquí cuando se publiquen.',
                'Nothing here yet' => 'Nada por aquí todavía',
                'There are no items in this archive right now.' => 'No hay elementos en este archivo por el momento.',
                'No matching results' => 'Sin resultados',
                'Try searching with a different keyword or browse our latest collection.' => 'Prueba buscar con otra palabra clave o explora nuestra colección.',
                'Page not found' => 'Página no encontrada',
                'Free Shipping' => 'Envío Gratis',
                'Free shipping' => 'Envío gratis',
                'Flat Rate' => 'Tarifa Plana',
                'Flat rate' => 'Tarifa plana',
                'Local Pickup' => 'Recogida Local',
                'Local pickup' => 'Recogida local',
                'Cash on delivery' => 'Contra reembolso',
            ),

            'zh' => array(
                '>Home<' => '>首页<',
                '>Shop<' => '>全部商品<',
                '>Cart<' => '>购物车<',
                '>Checkout<' => '>结账<',
                '>My account<' => '>我的账户<',
                '>My Account<' => '>我的账户<',
                '>About<' => '>关于我们<',
                '>About Us<' => '>关于我们<',
                '>Contact<' => '>联系我们<',
                '>Contact Us<' => '>联系我们<',
                '>All Products<' => '>全部商品<',
                '>Shipping &amp; Returns<' => '>配送与退换货<',
                '>Shipping & Returns<' => '>配送与退换货<',
                '>Privacy Policy<' => '>隐私政策<',
                '>Terms and Conditions<' => '>条款与条件<',
                '>View Cart<' => '>查看购物车<',
                '>View Product<' => '>查看商品<',
                '>Customer Care<' => '>客户服务<',
                '>Back to Home<' => '>返回首页<',
                '>Search<' => '>搜索<',
                'Search products...' => '搜索商品...',
                'Search the store...' => '搜索全站内容...',
                'Category:' => '分类：',
                'Categories:' => '分类：',
                'Tag:' => '标签：',
                'Tags:' => '标签：',
                'Journal &amp; Stories' => '精选志与故事',
                'No posts yet' => '暂时还没有文章',
                'New stories and guides will appear here once published.' => '发布新文章或选购指南后，将会自动显示在这里。',
                'Nothing here yet' => '这里暂时还是空的',
                'There are no items in this archive right now.' => '当前分类下还没有内容。',
                'No matching results' => '没有找到匹配的内容',
                'Try searching with a different keyword or browse our latest collection.' => '换一个关键词试试，或浏览我们的最新系列。',
                'Page not found' => '页面未找到',
                'Free Shipping' => '免运费',
                'Free shipping' => '免运费',
                'Flat Rate' => '统一运费',
                'Flat rate' => '统一运费',
                'Local Pickup' => '到店自提',
                'Local pickup' => '到店自提',
                'Cash on delivery' => '货到付款',
            ),
        ),
    );

    return $data;
}
