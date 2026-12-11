<?php
/**
 * Cindynow Multi-Language Curated Translation Dictionary
 * Languages: en (default), es (US Spanish), zh (Simplified Chinese)
 */

if (!defined('ABSPATH')) {
    exit;
}

function cindynow_ml_get_translations() {
    static $data = null;
    if ($data !== null) {
        return $data;
    }

    $site_name = function_exists('get_bloginfo') && get_bloginfo('name') ? esc_html(get_bloginfo('name')) : 'Cozy Home';
    $site_url  = function_exists('home_url') ? esc_html(home_url('/')) : '';

    $data = array(
        // ============================================================
        // 1. PRODUCT TRANSLATIONS (keyed by SKU for portability)
        // ============================================================
        'products' => array(
            'CN-FRAME-001' => array(
                'es' => array(
                    'name'  => 'Marco de Fotos de Vidrio Personalizado',
                    'short' => 'Un marco de vidrio cristalino independiente con impresión de gran nitidez. Elige tu tamaño y uno de nuestros diseños botánicos, o selecciona "Tu propia foto" y envíanos tu imagen respondiendo al correo de confirmación del pedido.',
                    'desc'  => "<p>Convierte tus recuerdos cotidianos en un detalle cálido sobre cualquier mesa. Cada Marco de Fotos de Vidrio Personalizado de {$site_name} cuenta con bordes pulidos que reflejan la luz natural en escritorios, mesas de noche y estanterías.</p>\n<ul>\n<li><strong>Tamaños disponibles:</strong> 4 pulgadas (ideal para escritorios y mesas de noche) y 6 pulgadas (perfecto para repisas y salas)</li>\n<li><strong>Personalizado o artístico:</strong> Elige entre nuestros diseños seleccionados o envíanos tu propia foto después de comprar</li>\n<li><strong>Empaque seguro para regalo:</strong> Protegido individualmente con espuma acolchada para llegar intacto a todo EE. UU.</li>\n</ul>",
                ),
                'zh' => array(
                    'name'  => '定制高清玻璃相框',
                    'short' => '立式高透水晶玻璃相框，画面色彩清透细腻。可选 4 寸或 6 寸，搭配精选植物艺术画芯，也可选择“使用自己的照片”，下单后回复确认邮件发图即可为您定制印制。',
                    'desc'  => "<p>让手机里珍藏的瞬间，成为家里最温暖的一角。每款 {$site_name} 定制玻璃相框均采用细腻抛光边角，摆在书桌、床头柜或书架上，在自然光下格外通透温润。</p>\n<ul>\n<li><strong>两种尺寸可选：</strong>4 英寸（适合书桌与床头柜）和 6 英寸（适合客厅置物架与装饰墙）</li>\n<li><strong>画芯或私人定制：</strong>内置 10 款温柔艺术画芯，也支持发送您自己的照片定制打印</li>\n<li><strong>安心防摔礼盒包装：</strong>独立加厚缓冲保护，全美安全直邮，送礼自用都贴心</li>\n</ul>",
                ),
            ),
            'CN-BALLOON-001' => array(
                'es' => array(
                    'name'  => 'Set de Globos Metálicos Champán y Crema (12 pzas)',
                    'short' => 'Un ramo curado de 12 globos metálicos en tonos champán dorado, crema mate y terracota cálida, con formas de estrella, luna creciente y círculos clásicos para celebraciones acogedoras en casa.',
                    'desc'  => "<p>Deja atrás los colores neón estridentes y celebra con una paleta cálida y atemporal. Nuestro set combina un brillo metálico suave con tonos neutros que lucen increíbles en cumpleaños, baby showers, despedidas y reuniones en casa.</p>\n<ul>\n<li><strong>Qué incluye:</strong> 12 globos metálicos de gran grosor (4 estrellas, 2 lunas crecientes y 6 redondos de 18 pulgadas) + cinta satinada y popote para inflar</li>\n<li><strong>Aire o helio:</strong> Válvula autosellante que mantiene el aire durante días y permite desinflar y reutilizar</li>\n<li><strong>Paleta cálida:</strong> Dorado champán, crema mate y terracota suave</li>\n</ul>",
                ),
                'zh' => array(
                    'name'  => '香槟奶油色铝箔气球套装（12只装）',
                    'short' => '精心搭配的 12 只暖调铝箔气球组合，融合香槟金、哑光奶油白与温暖陶土色，含星星、弯月与经典圆形造型，轻松打造温柔高级的家庭派对氛围。',
                    'desc'  => "<p>告别刺眼的俗气配色，用温柔耐看的奶油香槟色系点亮每一个重要日子。无论是生日派对、宝宝百日、新居乔迁还是周末家庭聚会，随手一拍都非常出片。</p>\n<ul>\n<li><strong>套装内容：</strong>12 只加厚铝箔气球（4 只星星、2 只弯月、6 只 18 寸圆形）+ 丝带与充气吸管</li>\n<li><strong>空气/氦气两用：</strong>自带自动封口设计，充气后可饱满保持数日，放气后还能重复使用</li>\n<li><strong>温柔配色：</strong>香槟金、哑光奶油白与低饱和陶土暖橘</li>\n</ul>",
                ),
            ),
            'CN-CANDLE-001' => array(
                'es' => array(
                    'name'  => 'Vela Aromática Artesanal en Vaso de Cerámica',
                    'short' => 'Vela de cera de soya natural vertida a mano en un vaso de cerámica crema mate moteada con tapa de roble cálido. Notas de vainilla tibia, cedro blanco y lino soleado.',
                    'desc'  => "<p>Aporta una luz serena y reconfortante a tu sala o dormitorio. Elaborada en pequeños lotes con cera de soya 100% vegetal y mecha de algodón para un aroma delicado y limpio.</p>\n<ul>\n<li><strong>Duración:</strong> Aprox. 40 horas de encendido (7.5 oz / 215 g)</li>\n<li><strong>Aroma:</strong> Vainilla cálida, cedro blanco y algodón suave</li>\n<li><strong>Vaso reutilizable:</strong> Al terminarse, lávalo y úsalo como taza, portalápices o maceta pequeña</li>\n</ul>",
                ),
                'zh' => array(
                    'name'  => '手工斑点陶瓷杯香薰蜡烛',
                    'short' => '小批量手工灌注的天然植物大豆蜡烛，搭配复古斑点奶油白哑光陶瓷杯与原木防尘盖。散发温暖香草、白雪松与阳光亚麻的舒缓清香。',
                    'desc'  => "<p>在傍晚点亮一盏温柔烛光，让客厅或卧室瞬间安静下来。采用 100% 天然植物大豆蜡与纯棉烛芯，燃烧干净无黑烟，香气柔和不刺鼻。</p>\n<ul>\n<li><strong>燃烧时长：</strong>约 40 小时（7.5 盎司 / 215 克）</li>\n<li><strong>香调层次：</strong>温暖香草豆、雪松木与晒过太阳的柔软棉麻</li>\n<li><strong>环保复用：</strong>蜡烛燃尽后洗净陶瓷杯，还可作为茶杯、化妆刷筒或迷你花盆</li>\n</ul>",
                ),
            ),
            'CN-VASE-001' => array(
                'es' => array(
                    'name'  => 'Florero Pequeño de Vidrio Ámbar Acanalado',
                    'short' => 'Delicado florero de vidrio acanalado vertical en cálido tono ámbar miel. Ideal para una flor fresca o ramitas secas en mesas de noche, escritorios y ventanas soleadas.',
                    'desc'  => "<p>Compacto para cualquier rincón, pero lleno de encanto cuando la luz de la mañana atraviesa sus estrías. Combínalo con manzanilla seca o agrúpalo sobre la mesa del comedor.</p>\n<ul>\n<li><strong>Medidas:</strong> 5.2 in de alto × 2.8 in de ancho (cuello estrecho que mantiene los tallos erguidos)</li>\n<li><strong>Material:</strong> Vidrio grueso teñido en cálido ámbar miel</li>\n<li><strong>Cuidado:</strong> Lavar suavemente a mano con agua tibia jabonosa</li>\n</ul>",
                ),
                'zh' => array(
                    'name'  => '暖琥珀色竖纹迷你玻璃花瓶',
                    'short' => '小巧温润的蜂蜜琥珀色竖纹玻璃花瓶，专为单支鲜花或干花束设计，摆放在床头柜、餐桌或阳光窗台，瞬间增添温柔光影。',
                    'desc'  => "<p>身材小巧不占空间，当清晨阳光透过玻璃竖纹洒在桌面时，呈现出迷人的暖金色光泽。插上两支洋甘菊干花或尤加利叶，随手一摆就是风景。</p>\n<ul>\n<li><strong>尺寸规格：</strong>高约 5.2 英寸 × 宽 2.8 英寸（小口径瓶口，轻松固定花枝不散乱）</li>\n<li><strong>材质工艺：</strong>加厚暖琥珀色通体染色玻璃，不易褪色</li>\n<li><strong>日常护理：</strong>温水轻柔手洗即可保持通透如新</li>\n</ul>",
                ),
            ),
            'CN-TRAY-001' => array(
                'es' => array(
                    'name'  => 'Bandeja Organizadora de Madera de Nogal Natural',
                    'short' => 'Bandeja ovalada tallada en madera maciza de nogal natural con bordes suaves. Mantiene llaves, anillos, auriculares y relojes ordenados en un solo lugar cálido.',
                    'desc'  => "<p>Dale a tus objetos diarios un rincón tranquilo y ordenado. Cada bandeja está pulida a mano con bordes ligeramente elevados y acabado de aceite vegetal que resalta la veta única de la madera.</p>\n<ul>\n<li><strong>Medidas:</strong> 8.3 in × 4.3 in × 0.8 in</li>\n<li><strong>Ideal para:</strong> Recibidores, escritorios de trabajo en casa y mesas de noche</li>\n<li><strong>Acabado natural:</strong> Cada pieza presenta vetas orgánicas únicas de nogal</li>\n</ul>",
                ),
                'zh' => array(
                    'name'  => '天然胡桃木桌面收纳托盘',
                    'short' => '整块天然黑胡桃木打磨而成的圆润椭圆收纳盘，贴心收拢玄关钥匙、戒指耳饰、耳机与手表，让桌面清爽有序又有木质温度。',
                    'desc'  => "<p>为每天随手放置的小物件安一个温柔的“家”。边缘经过圆弧柔滑倒角处理，表面采用天然植物木蜡油润养，保留胡桃木真实细腻的纹理质感。</p>\n<ul>\n<li><strong>尺寸规格：</strong>8.3 × 4.3 × 0.8 英寸</li>\n<li><strong>适用场景：</strong>玄关柜、居家办公书桌、床头置物</li>\n<li><strong>天然木纹：</strong>每一只都拥有独一无二的自然胡桃木纹路</li>\n</ul>",
                ),
            ),
            'CN-BASKET-001' => array(
                'es' => array(
                    'name'  => 'Cesta Tejida de Cuerda de Algodón',
                    'short' => 'Suave cesta organizadora bicolor en crema y avena tejida en cuerda de algodón natural. Perfecta para toallas enrolladas, controles remotos, cargadores o cuidado facial.',
                    'desc'  => "<p>El desorden desaparece cuando tiene un lugar suave donde descansar. Cosida firmemente con cuerda de algodón natural transpirable, mantiene su forma redondeada sin rayar muebles de madera.</p>\n<ul>\n<li><strong>Medidas:</strong> 9.5 in de diámetro × 5.5 in de alto</li>\n<li><strong>Material:</strong> 100% cuerda de algodón natural suave, sin plásticos rígidos ni bordes filosos</li>\n<li><strong>Cuidado:</strong> Limpieza localizada o lavado suave a mano y secado al aire</li>\n</ul>",
                ),
                'zh' => array(
                    'name'  => '奶油燕麦色棉绳编织收纳篮',
                    'short' => '温柔的奶油白与燕麦双拼色手工棉绳小收纳篮，柔软不刮伤木质桌面，轻松收纳卷叠小毛巾、遥控器、充电线或日常护肤品。',
                    'desc'  => "<p>有了柔软好看的收纳篮，杂乱桌面立刻变得治愈整洁。采用透气天然纯棉绳紧密缝制，立体挺括且触感亲肤，摆在书架、客厅茶几或婴儿房都很安心。</p>\n<ul>\n<li><strong>尺寸规格：</strong>直径 9.5 英寸 × 高 5.5 英寸</li>\n<li><strong>材质安全：</strong>100% 天然纯棉编织绳，无异味、无尖锐边角</li>\n<li><strong>清洁方式：</strong>局部擦拭或轻柔手洗后自然晾干</li>\n</ul>",
                ),
            ),
        ),

        // ============================================================
        // 2. CATEGORY TRANSLATIONS (keyed by slug)
        // ============================================================
        'categories' => array(
            'photo-frames' => array(
                'es' => array(
                    'name' => 'Marcos de Fotos',
                    'desc' => 'Marcos de vidrio minimalistas diseñados para lucir tus fotos y recuerdos favoritos.',
                ),
                'zh' => array(
                    'name' => '玻璃相框',
                    'desc' => '极简通透的定制玻璃相框，为桌面与礼物留住温暖回忆。',
                ),
            ),
            'party-balloons' => array(
                'es' => array(
                    'name' => 'Fiesta y Globos',
                    'desc' => 'Globos metálicos en tonos cálidos y detalles festivos para cumpleaños y reuniones acogedoras.',
                ),
                'zh' => array(
                    'name' => '派对与气球',
                    'desc' => '低饱和香槟奶油色铝箔气球与温馨派对装饰小物。',
                ),
            ),
            'baby-nursery' => array(
                'es' => array(
                    'name' => 'Bebé y Crianza',
                    'desc' => 'Fundas térmicas acolchadas para biberones de cuello ancho con ventana de medición.',
                ),
                'zh' => array(
                    'name' => '温馨母婴',
                    'desc' => '绗缝纯棉宽口径奶瓶保温防摔套与柔和实用的日常育儿小物。',
                ),
            ),
            'home-decor' => array(
                'es' => array(
                    'name' => 'Decoración del Hogar',
                    'desc' => 'Velas artesanales de cerámica, floreros de vidrio ámbar y pequeños acentos cálidos.',
                ),
                'zh' => array(
                    'name' => '家居摆件',
                    'desc' => '手工陶瓷香薰蜡烛、琥珀玻璃花瓶等提升居家幸福感的小物。',
                ),
            ),
            'cozy-storage' => array(
                'es' => array(
                    'name' => 'Organización Cálida',
                    'desc' => 'Bandejas de nogal natural y cestas tejidas de algodón para mantener tus espacios serenos.',
                ),
                'zh' => array(
                    'name' => '温馨收纳',
                    'desc' => '天然胡桃木收纳盘与纯棉编织收纳篮，让每个角落井井有条。',
                ),
            ),
        ),

        // ============================================================
        // 3. ATTRIBUTE LABELS & VARIATION OPTION LABELS
        // ============================================================
        'attributes' => array(
            'Size' => array('es' => 'Tamaño', 'zh' => '尺寸'),
            'Design' => array('es' => 'Diseño', 'zh' => '款式'),
            '4 inch' => array('es' => '4 pulgadas', 'zh' => '4 英寸'),
            '6 inch' => array('es' => '6 pulgadas', 'zh' => '6 英寸'),
            'Your Own Photo' => array('es' => 'Tu propia foto', 'zh' => '使用自己的照片'),
        ),

        // ============================================================
        // 4. STANDARD PAGES (keyed by post_name / slug)
        // ============================================================
        'pages' => array(
            'about' => array(
                'es' => array(
                    'title'   => 'Sobre Nosotros',
                    'content' => <<<HTML
<p>Bienvenido a <strong>{$site_name}</strong> — una tienda acogedora dedicada a pequeños detalles cálidos y táctiles que aportan calma y alegría a los hogares.</p>
<h2>Por qué empezamos</h2>
<p>Creemos que un hogar especial se construye con pequeños gestos: un marco de vidrio iluminado por el sol con una foto querida, una vela de vainilla y cedro al final del día, una bandeja de nogal que ordena tus llaves o un ramo de globos metálicos champán para celebrar a alguien especial.</p>
<h2>Nuestra promesa</h2>
<ul>
<li><strong>Paleta cálida y armoniosa:</strong> Tonos crema, madera natural, ámbar y terracota suave que combinan fácilmente en cualquier espacio.</li>
<li><strong>Empaque cuidadoso:</strong> Cada marco de vidrio, florero y vela de cerámica se protege individualmente para llegar seguro a todo EE. UU.</li>
<li><strong>Atención cercana:</strong> ¿Dudas sobre tamaños, fotos personalizadas o envíos? Escríbenos desde nuestra <a href="/contact/">página de Contacto</a> y te responderemos en menos de 24 horas.</li>
</ul>
HTML,
                ),
                'zh' => array(
                    'title'   => '关于我们',
                    'content' => <<<HTML
<p>欢迎来到 <strong>{$site_name}</strong> —— 一家专注于温馨、有质感家居与派对小物的小店，致力于用点滴细节为家庭带去日常的平静与欢喜。</p>
<h2>我们的初心</h2>
<p>我们始终相信，不需要大动干戈的装修，也能让家充满温度：一只阳光下晶莹通透的玻璃相框、一盏晚餐后轻轻摇曳的香草雪松蜡烛、一只收纳钥匙的胡桃木托盘，或是一束为家人庆生的温柔香槟色铝箔气球，都能瞬间点亮整个房间。</p>
<h2>我们的承诺</h2>
<ul>
<li><strong>统一温暖的美学色调：</strong>奶油白、天然木色、暖琥珀与柔和陶土橘，怎么搭配都自然耐看。</li>
<li><strong>严实贴心的防摔包装：</strong>每件玻璃相框、花瓶与陶瓷蜡烛都经过独立加厚缓冲包装，安全送达全美各地。</li>
<li><strong>真诚快速的人工客服：</strong>无论您对尺寸、定制发图还是物流有任何疑问，随时通过<a href="/contact/">联系我们</a>页面留言，我们将在 24 小时内回复。</li>
</ul>
HTML,
                ),
            ),
            'contact' => array(
                'es' => array(
                    'title' => 'Contáctanos',
                    'replacements' => array(
                        'Have a question about your order, sending a custom photo for a glass frame, or planning a party with our foil balloon sets? We’d love to hear from you.' => '¿Tienes alguna pregunta sobre tu pedido, cómo enviar una foto personalizada para un marco de vidrio o cómo planear tu fiesta con nuestros globos metálicos? Nos encantará ayudarte.',
                        'Customer Care Hours:' => 'Horario de atención:',
                        'Monday – Saturday, 9:00 AM – 6:00 PM EST (we typically reply within 24 hours).' => 'Lunes a sábado, 9:00 AM – 6:00 PM EST (normalmente respondemos en menos de 24 horas).',
                    ),
                ),
                'zh' => array(
                    'title' => '联系我们',
                    'replacements' => array(
                        'Have a question about your order, sending a custom photo for a glass frame, or planning a party with our foil balloon sets? We’d love to hear from you.' => '无论是咨询订单进度、发送定制玻璃相框照片，还是挑选派对铝箔气球搭配，我们都非常乐意为您服务。',
                        'Customer Care Hours:' => '客服服务时间：',
                        'Monday – Saturday, 9:00 AM – 6:00 PM EST (we typically reply within 24 hours).' => '周一至周六 9:00 – 18:00（美东时间，通常在 24 小时内回复）。',
                    ),
                ),
            ),
            'refund_returns' => array(
                'es' => array(
                    'title'   => 'Envíos y Devoluciones',
                    'content' => <<<HTML
<h2>Envíos dentro de EE. UU.</h2>
<ul>
<li><strong>Tiempo de preparación:</strong> Empacamos cuidadosamente cada pedido en 2 a 3 días hábiles (los marcos personalizados con foto toman de 3 a 4 días hábiles).</li>
<li><strong>Tarifas de envío:</strong> Envío estándar rastreable a todo EE. UU. por tarifa fija de <strong>$5.99</strong>, y <strong>Envío Gratis</strong> automático en pedidos mayores a <strong>$49</strong>.</li>
<li><strong>Tiempo estimado de entrega:</strong> De 7 a 12 días hábiles en los 50 estados con número de seguimiento por correo electrónico.</li>
</ul>
<h2>Devoluciones fáciles por 30 días</h2>
<p>Queremos que ames todo lo que recibas. Los artículos sin usar en su empaque original pueden devolverse dentro de los <strong>30 días</strong> posteriores a la entrega para un reembolso completo o cambio.</p>
<h2>Artículos dañados o incompletos</h2>
<p>Si algún marco de vidrio, florero, vela o set de globos llega dañado, escríbenos en nuestra <a href="/contact/">página de Contacto</a> con tu número de pedido y una foto dentro de los 30 días. Enviaremos un reemplazo gratuito o un reembolso completo de inmediato.</p>
HTML,
                ),
                'zh' => array(
                    'title'   => '配送与退换货政策',
                    'content' => <<<HTML
<h2>美国境内配送说明</h2>
<ul>
<li><strong>备货打包时间：</strong>常规订单将在 2–3 个工作日内细心打包发出（私人照片定制玻璃相框需 3–4 个工作日印制）。</li>
<li><strong>运费标准：</strong>全美标准带物流追踪运费为 <strong>$5.99</strong>，单笔订单满 <strong>$49</strong> 自动享受<strong>美国境内免运费</strong>。</li>
<li><strong>预计送达时间：</strong>覆盖全美 50 个州，约 7–12 个工作日送达，发货后通过邮件发送物流单号。</li>
</ul>
<h2>30 天无忧退换货</h2>
<p>我们希望您真心喜爱带回家的每一件小物。商品在签收后 <strong>30 天内</strong>，如未使用且保留原包装，均可申请全额退款或换货。</p>
<h2>破损或漏发保障</h2>
<p>如玻璃相框、花瓶、陶瓷蜡烛或气球套装在运输中出现破损或配件缺失，请在签收后 30 天内通过<a href="/contact/">联系我们</a>页面附上订单号和照片，我们将第一时间免费补发新品或为您全额退款。</p>
HTML,
                ),
            ),
            'privacy-policy' => array(
                'es' => array(
                    'title'   => 'Política de Privacidad',
                    'content' => <<<HTML
<p>En <strong>{$site_name}</strong> ({$site_url}) respetamos tu privacidad y protegemos tus datos personales.</p>
<h2>Información que recopilamos</h2>
<p>Cuando realizas un pedido o nos escribes, solo recopilamos los datos necesarios para procesar tu compra y brindarte soporte: tu nombre, dirección de envío en EE. UU., correo electrónico y detalles del pedido.</p>
<h2>Cómo usamos tu información</h2>
<ul>
<li>Para preparar, enviar y dar seguimiento a tus pedidos.</li>
<li>Para imprimir las fotografías personales que nos envíes voluntariamente para marcos personalizados (se usan exclusivamente para fabricar tu pedido).</li>
<li>Para responder a tus consultas de atención al cliente.</li>
</ul>
<h2>Protección de datos y contacto</h2>
<p>Nunca vendemos ni alquilamos tus datos personales a terceros. Para solicitar acceso o eliminación de tu información, contáctanos a través de nuestra <a href="/contact/">página de Contacto</a>.</p>
HTML,
                ),
                'zh' => array(
                    'title'   => '隐私政策',
                    'content' => <<<HTML
<p>在 <strong>{$site_name}</strong>（{$site_url}），我们高度尊重您的隐私，并致力于保护您的个人信息安全。</p>
<h2>我们收集的信息</h2>
<p>当您在店内下单或联系我们时，我们仅收集完成订单和提供售后服务所必需的信息，例如您的姓名、美国收货地址、电子邮箱及订单明细。</p>
<h2>信息使用方式</h2>
<ul>
<li>用于处理、打包、寄送您的订单并提供物流追踪通知。</li>
<li>用于为您印制定制玻璃相框所提交的个人照片（照片仅用于制作您的专属订单，绝不作他用）。</li>
<li>用于回复您的售前咨询与售后协助。</li>
</ul>
<h2>数据保护与联系</h2>
<p>我们绝不向任何第三方出售或出租您的个人资料。如需查询或删除您的个人信息，请随时通过<a href="/contact/">联系我们</a>页面与我们联系。</p>
HTML,
                ),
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
        // 5. UI, NAVIGATION, HEADER, FOOTER, HOMEPAGE & SHIPPING STRINGS
        // ============================================================
        'strings' => array(
            'es' => array(
                // Announcement bar & Header nav (v2.0.0 standalone + legacy)
                'Free Shipping on Orders Over $49 &nbsp;&middot;&nbsp; Curated Home Goods &amp; Everyday Finds' => 'Envío gratis en pedidos de $49+ &nbsp;&middot;&nbsp; Hogar cálido y hallazgos cotidianos',
                'Free U.S. Shipping on Orders Over $49 &nbsp;&middot;&nbsp; Cozy Home Goods &amp; Celebration Finds' => 'Envío gratis en EE. UU. en pedidos de $49+ &nbsp;&middot;&nbsp; Hogar cálido y detalles de celebración',
                'Cozy Home Goods & Celebration Finds' => 'Hogar Cálido y Artículos de Celebración',
                'Cozy Home Goods &amp; Celebration Finds' => 'Hogar Cálido y Artículos de Celebración',
                '>Cart<' => '>Carrito<',
                '>Checkout<' => '>Finalizar compra<',
                '>My account<' => '>Mi cuenta<',
                '>Terms and Conditions<' => '>Términos y Condiciones<',
                'Free U.S. Shipping on Orders Over $49' => 'Envío gratis en EE. UU. en pedidos de $49+',
                'Free Shipping on Orders Over $49' => 'Envío gratis en pedidos de $49+',
                '>Home<' => '>Inicio<',
                '>Shop<' => '>Tienda<',
                '>Photo Frames<' => '>Marcos de Fotos<',
                '>Party &amp; Balloons<' => '>Fiesta y Globos<',
                '>Party & Balloons<' => '>Fiesta y Globos<',
                '>Baby &amp; Nursery<' => '>Bebé y Crianza<',
                '>Baby & Nursery<' => '>Bebé y Crianza<',
                '>Home Decor<' => '>Decoración<',
                '>Cozy Storage<' => '>Organización<',
                '>About<' => '>Nosotros<',
                '>About Us<' => '>Sobre Nosotros<',
                '>Contact<' => '>Contacto<',
                '>All Products<' => '>Todos los productos<',
                ">About {$site_name}<" => ">Sobre {$site_name}<",
                '>Contact Us<' => '>Contáctanos<',
                '>Shipping &amp; Returns<' => '>Envíos y Devoluciones<',
                '>Shipping &amp; Support<' => '>Envíos y Soporte<',
                '>Privacy Policy<' => '>Política de Privacidad<',
                '>View Cart<' => '>Ver Carrito<',
                '>Customer Care<' => '>Atención al Cliente<',
                '>U.S. Delivery<' => '>Envíos en EE. UU.<',

                // Standalone v2.0.0 Footer, Hero, Categories, Story, FAQ, CTA & Templates
                'Small touches that make home feel warmer. Thoughtfully curated home decor, gifts, and everyday essentials designed to bring calm and joy into your space.' => 'Pequeños detalles que hacen tu hogar más cálido. Decoración, regalos y básicos cotidianos cuidadosamente seleccionados para aportar calma y alegría a tu espacio.',
                'Tracked standard shipping with complimentary delivery on qualifying orders over $49.' => 'Envío estándar con seguimiento y entrega gratuita en pedidos elegibles mayores a $49.',
                'Questions about an order? Reach out anytime through our Contact page — we reply within 24 hours.' => '¿Dudas sobre un pedido? Escríbenos en cualquier momento en nuestra página de Contacto — respondemos en menos de 24 horas.',
                'Warm little finds for everyday living.' => 'Pequeños hallazgos cálidos para disfrutar cada día.',
                'Thoughtfully curated · Packed with care' => 'Curaduría cálida · Empacado con cuidado',
                'Warm Home &amp; Everyday Goods' => 'Hogar Cálido y Esenciales Cotidianos',
                'Discover curated glass photo frames, warm-toned celebration accents, hand-poured candles, and natural home organizers — thoughtfully selected for cozy everyday spaces and memorable moments.' => 'Descubre marcos de vidrio, detalles cálidos de celebración, velas artesanales y organizadores naturales — seleccionados con cariño para espacios acogedores y momentos inolvidables.',
                'Free shipping $49+' => 'Envío gratis $49+',
                'Thoughtful pieces for every room' => 'Detalles cálidos para cada habitación',
                'Free Shipping' => 'Envío Gratis',
                'Complimentary tracked delivery on qualifying orders over $49' => 'Entrega con seguimiento sin costo en pedidos elegibles mayores a $49',
                'From daily desk calm to weekend celebrations, explore our four signature collections.' => 'Desde escritorios serenos hasta celebraciones de fin de semana, explora nuestras cuatro colecciones.',
                'From daily desk calm to gentle nursery essentials, explore our four signature collections.' => 'Desde escritorios serenos hasta esenciales suaves para bebé, explora nuestras cuatro colecciones.',
                'Quilted insulated wide-neck baby bottle sleeves with peek-a-boo scale windows.' => 'Fundas térmicas acolchadas para biberones de cuello ancho con ventana transparente para ver el nivel.',
                'Featured Showcase' => 'Selección Destacada',
                'Warm essentials for home &amp; nursery' => 'Esenciales cálidos para el hogar y el bebé',
                'Preview our curated demo pieces — replace photos, prices, and links anytime in the visual editor.' => 'Vista previa de nuestras piezas destacadas — cambia fotos, precios y enlaces en el editor visual cuando quieras.',
                'New Arrival' => 'Novedad',
                'Quilted Insulated Wide-Neck Baby Bottle Sleeve' => 'Funda Térmica Acolchada para Biberón de Cuello Ancho',
                'Thermal foil-lined cotton quilted bottle cover with a clear side scale window, drawstring top, and cushioned anti-drop protection for wide-neck glass bottles.' => 'Funda de algodón acolchado con forro térmico de aluminio, ventana lateral para ver los mililitros, cierre con cordón y protección antigolpes para biberones de vidrio de cuello ancho.',
                'Scale Window' => 'Ventana de Escala',
                'Thermal Foil' => 'Forro Térmico',
                'Anti-Drop' => 'Antigolpes',
                'Hand-Poured Ceramic Scented Candle' => 'Vela Aromática Artesanal en Vaso de Cerámica',
                'Clean-burning natural soy wax candle in a speckled matte cream ceramic jar with notes of warm vanilla, white cedar, and sunlit linen.' => 'Vela de cera de soya natural en vaso de cerámica crema mate moteada con notas de vainilla tibia, cedro blanco y lino soleado.',
                '100% Soy Wax' => '100% Cera de Soya',
                '40h Burn' => '40 h de Duración',
                'Woven Cotton Rope Storage Basket' => 'Cesta Tejida de Cuerda de Algodón',
                'Soft two-tone cream and oatmeal cotton rope organizer ideal for nursery tables, rolled towels, bottles, and everyday bedside essentials.' => 'Organizador suave de cuerda de algodón bicolor crema y avena, ideal para mesas de bebé, toallas, biberones y básicos diarios.',
                'Soft Cotton' => 'Algodón Suave',
                'Nursery Friendly' => 'Ideal para Bebé',
                '>View Product<' => '>Ver Producto<',
                'Demo preview shown above — once you publish WooCommerce products, they will replace these sample cards automatically.' => 'Vista previa de ejemplo — al publicar tus productos en WooCommerce, estas tarjetas se reemplazarán automáticamente.',
                'Crystal-clear glass frames made for desks, shelves &amp; thoughtful gifts.' => 'Marcos de vidrio cristalino para escritorios, repisas y regalos especiales.',
                'Warm champagne &amp; cream celebration accents for tasteful gatherings.' => 'Detalles de celebración en champán y crema para reuniones con estilo.',
                'Hand-poured ceramic candles and ribbed glass vases for cozy spaces.' => 'Velas artesanales en cerámica y floreros de vidrio acanalado para espacios cálidos.',
                'Natural wood trays and woven cotton rope baskets for calm organization.' => 'Bandejas de madera natural y cestas tejidas de algodón para organizar con calma.',
                'Add your favorites right to your cart — simple checkout, transparent pricing, and tracked shipping.' => 'Agrega tus favoritos al carrito — pago sencillo, precios claros y envío con seguimiento.',
                'We believe you do not need a major renovation to love coming home. A warm scent on the coffee table, a favorite photo framed in glass, or soft neutral accents for a gathering can instantly brighten the room.' => 'Creemos que no necesitas una gran remodelación para amar volver a casa. Un aroma cálido en la mesa, una foto especial en vidrio o detalles neutros iluminan cualquier espacio al instante.',
                'Every piece is carefully checked before shipping so it arrives looking just as warm in person as it does in the morning light.' => 'Revisamos cada pieza antes de enviarla para que llegue tan cálida y especial como la ves en las fotos.',
                'Boutique look and tactile materials crafted for everyday budgets.' => 'Estilo boutique y materiales agradables pensados para el día a día.',
                'Gift Ready' => 'Listo para Regalar',
                'Timeless neutral palettes that make housewarming and birthday gifting easy.' => 'Paletas neutras atemporales ideales para regalar en cumpleaños o inauguración de casa.',
                'Have a question about an order? We reply to every message within 24 hours.' => '¿Dudas con tu pedido? Respondemos cada mensaje en menos de 24 horas.',
                'Everything customers need to know about shipping, packaging, custom orders, and returns.' => 'Todo lo que necesitas saber sobre envíos, empaque, pedidos personalizados y devoluciones.',
                'How much is standard shipping and how long does delivery take?' => '¿Cuánto cuesta el envío estándar y cuánto tarda la entrega?',
                'Orders are carefully packed within 2–3 business days. Qualifying orders over $49 automatically receive free standard shipping at checkout with full tracking updates.' => 'Cada pedido se empaca cuidadosamente en 2–3 días hábiles. Los pedidos elegibles mayores a $49 reciben envío estándar gratis automáticamente al pagar con seguimiento completo.',
                'Are fragile items like glass and ceramics safely packed?' => '¿Los artículos frágiles como vidrio y cerámica van bien protegidos?',
                'Yes! Every fragile piece is individually cushioned inside protective packaging so it arrives intact and ready to display or gift.' => '¡Sí! Cada pieza frágil se acolcha individualmente dentro de un empaque protector para que llegue intacta y lista para lucir o regalar.',
                'What is your return and replacement policy?' => '¿Cuál es su política de devoluciones y reemplazos?',
                'Unused items in their original packaging can be returned within 30 days of delivery. If anything arrives damaged or imperfect, reach out with a quick photo and we will send a free replacement right away.' => 'Los artículos sin usar en su empaque original pueden devolverse dentro de los 30 días posteriores a la entrega. Si algo llega dañado, envíanos una foto y te enviaremos un reemplazo gratis de inmediato.',
                'How can I contact customer support?' => '¿Cómo puedo contactar a atención al cliente?',
                'Simply send us a message through our Contact page with your order number and question. Our team replies to every message within 24 hours.' => 'Envíanos un mensaje desde nuestra página de Contacto con tu número de pedido y consulta. Nuestro equipo responde en menos de 24 horas.',
                'Explore our curated home decor, personalized gifts, and warm everyday essentials — free shipping on qualifying orders over $49.' => 'Explora nuestra decoración acogedora, regalos personalizados y esenciales cotidianos — envío gratis en pedidos elegibles mayores a $49.',
                'on qualifying orders over $49' => 'en pedidos elegibles mayores a $49',
                '30-Day Easy Returns' => '30 Días de Devoluciones Fáciles',
                'with friendly customer support' => 'con atención al cliente cercana',
                'Your featured products will appear here' => 'Tus productos destacados aparecerán aquí',
                'Publish products in WooCommerce → Products and they will automatically display in this 3-column cozy showcase.' => 'Publica tus productos en WooCommerce → Productos y se mostrarán automáticamente en esta galería de 3 columnas.',
                'Add Your First Product' => 'Agregar tu primer producto',
                'Ready for your online store' => 'Listo para tu tienda en línea',
                'Install and activate the free WooCommerce plugin to display your products, shopping cart, and checkout right in this section.' => 'Instala y activa el plugin gratuito WooCommerce para mostrar tus productos, carrito y proceso de pago en esta sección.',
                'Install WooCommerce' => 'Instalar WooCommerce',
                'Journal &amp; Stories' => 'Diario e Historias',
                'Warm living ideas, styling notes, and updates from our shop.' => 'Ideas para un hogar cálido, consejos de estilo y novedades de nuestra tienda.',
                'No posts yet' => 'Aún no hay publicaciones',
                'New stories and guides will appear here once published.' => 'Las nuevas historias y guías aparecerán aquí cuando se publiquen.',
                'Nothing here yet' => 'Nada por aquí todavía',
                'There are no items in this archive right now.' => 'No hay elementos en este archivo por el momento.',
                'No matching results' => 'Sin resultados',
                'Try searching with a different keyword or browse our latest collection.' => 'Prueba buscar con otra palabra clave o explora nuestra colección.',
                'This corner looks empty' => 'Este rincón parece vacío',
                'The page you were looking for may have moved or no longer exists. Try searching below or head back home.' => 'La página que buscas puede haberse movido o ya no existe. Intenta buscar abajo o vuelve al inicio.',
                '>Back to Home<' => '>Volver al Inicio<',
                'Search products, guides, or pages...' => 'Buscar productos, guías o páginas...',
                'Search the store...' => 'Buscar en la tienda...',
                '>Search<' => '>Buscar<',

                // Footer prose
                'Small touches that make home feel warmer. From personalized glass photo frames and party foil balloons to cozy candles and desk organizers — curated for everyday joy across the USA.' => 'Pequeños detalles que hacen tu hogar más cálido. Desde marcos de vidrio personalizados y globos metálicos hasta velas aromáticas y organizadores — seleccionados para disfrutar cada día en EE. UU.',
                'Tracked shipping to all 50 U.S. states. Free standard shipping on orders over $49.' => 'Envíos con seguimiento a los 50 estados de EE. UU. Envío estándar gratis en pedidos de $49+.',
                'Questions? Reach us anytime via our <a href="/contact/">Contact page</a> — we reply within 24 hours.' => '¿Preguntas? Escríbenos en nuestra <a href="/contact/">página de Contacto</a> — respondemos en 24 horas.',
                'Warm little finds for home &amp; celebration.' => 'Detalles cálidos para el hogar y tus celebraciones.',
                'Currency: USD ($) &nbsp;&middot;&nbsp; Shipping across the United States' => 'Moneda: USD ($) &nbsp;&middot;&nbsp; Envíos a todo Estados Unidos',

                // Homepage hero
                "{$site_name} &middot; Warm Home &amp; Celebration Goods" => "{$site_name} &middot; Hogar Cálido y Celebraciones",
                'Small touches that make home feel warmer.' => 'Pequeños detalles que hacen tu hogar más cálido.',
                'Discover personalized glass photo frames, warm-toned foil balloons, hand-poured candles, and natural home organizers &mdash; thoughtfully curated for cozy everyday spaces and memorable moments across the U.S.' => 'Descubre marcos de fotos de vidrio personalizados, globos metálicos en tonos cálidos, velas artesanales y organizadores naturales &mdash; seleccionados con cariño para espacios acogedores y momentos especiales en EE. UU.',
                '>Shop All Goods<' => '>Ver la Tienda<',
                '>Explore Categories<' => '>Explorar Colecciones<',
                'Free U.S. shipping $49+' => 'Envío gratis EE. UU. $49+',
                'Gift-ready packaging' => 'Empaque listo para regalo',
                '30-day easy returns' => 'Devoluciones en 30 días',
                'Curated Cozy Finds' => 'Selección Acogedora',
                'Starting from $10 &middot; Ships nationwide' => 'Desde $10 &middot; Envíos a todo EE. UU.',

                // Homepage trust strip
                'Free U.S. Shipping' => 'Envío Gratis en EE. UU.',
                'Complimentary tracked delivery on all orders over $49' => 'Entrega con seguimiento sin costo en pedidos mayores a $49',
                'Packed With Care' => 'Empacado con Cuidado',
                'Double-cushioned boxes so glass &amp; ceramics arrive safe' => 'Cajas con doble protección para que el vidrio y cerámica lleguen intactos',
                'Warm Aesthetic' => 'Estética Cálida',
                'Cohesive neutral tones that blend easily into any room' => 'Tonos neutros armoniosos que combinan en cualquier habitación',
                '30-Day Returns' => '30 Días de Devolución',
                'Simple exchanges &amp; friendly support within 24 hours' => 'Cambios sencillos y soporte amable en menos de 24 horas',

                // Homepage categories section
                'Shop by Collection' => 'Comprar por Colección',
                'Curated for every corner' => 'Pensado para cada rincón',
                'From daily desk calm to weekend birthday celebrations, explore our four signature collections.' => 'Desde escritorios serenos hasta celebraciones de fin de semana, explora nuestras cuatro colecciones.',
                '>View Full Catalog<' => '>Ver Catálogo Completo<',
                'Crystal-clear personalized glass frames for desks &amp; gifts.' => 'Marcos de vidrio personalizados para escritorios y regalos.',
                'Champagne &amp; cream foil balloon sets for tasteful celebrations.' => 'Sets de globos metálicos champán y crema para fiestas con estilo.',
                'Soy ceramic candles and ribbed amber glass bud vases.' => 'Velas de soya en cerámica y floreros acanalados ámbar.',
                'Natural walnut valet trays and woven cotton rope baskets.' => 'Bandejas de nogal natural y cestas tejidas de algodón.',

                // Homepage featured products
                'Customer Favorites' => 'Favoritos de Nuestros Clientes',
                'Everyday cozy bestsellers' => 'Los más queridos para tu hogar',
                'Add your favorites right to your cart &mdash; simple checkout, transparent pricing, and tracked U.S. shipping.' => 'Agrega tus favoritos directo al carrito &mdash; pago sencillo, precios claros y envío rastreable en EE. UU.',

                // Homepage story
                'Our Philosophy' => 'Nuestra Filosofía',
                'Thoughtful little goods, never cluttered.' => 'Pequeños objetos con sentido, nunca saturados.',
                "We started {$site_name} with a simple belief: you don’t need an expensive renovation to love coming home. A warm scent on the coffee table, a favorite photo framed in glass, or soft neutral balloons for a family birthday can instantly brighten the room." => "Creamos {$site_name} con una idea simple: no necesitas una gran remodelación para amar volver a casa. Un aroma suave en la mesa, una foto especial en vidrio o unos globos neutros para un cumpleaños en familia iluminan cualquier espacio al instante.",
                '>Read Our Story<' => '>Conoce Nuestra Historia<',
                "Why Shop With {$site_name}" => "Por Qué Elegir {$site_name}",
                'Designed for effortless gifting &amp; cozy living' => 'Pensado para regalar y disfrutar en casa',
                'Every piece is hand-checked before shipping so it arrives looking just as warm in person as it does in the morning light.' => 'Revisamos cada pieza antes de enviarla para que llegue tan cálida y especial como la ves en las fotos.',
                'Honest Pricing' => 'Precios Justos',
                'Boutique look and tactile materials starting from just $10.' => 'Estilo boutique y materiales agradables desde solo $10.',
                'Safe Delivery' => 'Entrega Segura',
                'Extra protective wrapping for glass frames, vases, and ceramic jars.' => 'Protección extra para marcos de vidrio, floreros y velas.',
                'Celebration Ready' => 'Listo para Celebrar',
                'Reusable self-sealing foil balloons in muted aesthetic palettes.' => 'Globos metálicos reutilizables en tonos neutros elegantes.',
                'Real Human Help' => 'Atención Humana Real',
                'Have a question about an order? We reply to every message within 24h.' => '¿Dudas con tu pedido? Respondemos cada mensaje en 24 h.',

                // Homepage FAQ
                'Helpful Details' => 'Detalles Útiles',
                'Frequently asked questions' => 'Preguntas frecuentes',
                'Everything you need to know about shipping, foil balloons, custom frames, and returns.' => 'Todo lo que necesitas saber sobre envíos, globos metálicos, marcos personalizados y devoluciones.',
                'How much is shipping within the United States?' => '¿Cuánto cuesta el envío dentro de Estados Unidos?',
                'Standard tracked U.S. shipping is a flat $5.99, and orders over $49 automatically qualify for Free U.S. Shipping at checkout. Most orders arrive within 7&ndash;12 business days with full tracking updates.' => 'El envío estándar con seguimiento en EE. UU. tiene una tarifa fija de $5.99, y los pedidos mayores a $49 obtienen Envío Gratis automáticamente al pagar. La mayoría llega en 7&ndash;12 días hábiles.',
                'Can the foil balloons be filled with regular air or helium?' => '¿Los globos metálicos se pueden inflar con aire normal o helio?',
                'Yes! Every balloon in our Champagne &amp; Cream Foil Balloon Set works with both helium (to float) and regular air (using the included straw). Each balloon features a self-sealing valve so you can gently deflate and reuse them.' => '¡Sí! Todos los globos de nuestro set funcionan tanto con helio (para flotar) como con aire normal usando el popote incluido. Cada globo tiene válvula autosellante para desinflarlos y reutilizarlos.',
                'How do I send my own photo for the Personalized Glass Photo Frame?' => '¿Cómo envío mi propia foto para el Marco de Vidrio Personalizado?',
                'Simply pick your frame size, choose "Your Own Photo" on the product page, and complete checkout. Right after ordering, reply to your confirmation email (or message us on our Contact page with your Order ID) and attach your photo.' => 'Solo elige el tamaño del marco, selecciona "Tu propia foto" en la página del producto y completa tu pedido. Luego responde al correo de confirmación (o escríbenos en Contacto con tu número de pedido) adjuntando tu foto.',
                'What if a glass or ceramic item arrives damaged?' => '¿Qué pasa si un artículo de vidrio o cerámica llega dañado?',
                'We cushion every fragile item carefully, but if anything arrives cracked or imperfect, send us a quick photo within 30 days and we’ll ship a free replacement right away.' => 'Protegemos cuidadosamente cada pieza frágil, pero si algo llega roto o dañado, envíanos una foto dentro de los 30 días y te mandaremos un reemplazo gratis de inmediato.',

                // Homepage bottom CTA
                'Ready to brighten your space?' => '¿Listo para darle calidez a tu espacio?',
                'Explore our cozy home decor, personalized glass frames, and warm celebration balloons &mdash; free U.S. shipping on orders over $49.' => 'Explora nuestra decoración acogedora, marcos de vidrio personalizados y globos de celebración &mdash; envío gratis en EE. UU. desde $49.',
                '>Browse the Shop<' => '>Explorar la Tienda<',

                // Product page perks & meta
                'Category:' => 'Categoría:',
                'Categories:' => 'Categorías:',
                'on orders over $49' => 'en pedidos mayores a $49',
                'Thoughtful Packaging' => 'Empaque Cuidadoso',
                '— gift-ready &amp; safely cushioned' => '— listo para regalo y bien protegido',
                '30-Day Hassle-Free Returns' => '30 Días de Devoluciones Fáciles',
                'with friendly support' => 'con atención cercana',

                // Shipping & Demo Payment labels
                'Standard U.S. Shipping (7–12 Business Days)' => 'Envío estándar EE. UU. (7–12 días hábiles)',
                'Free U.S. Shipping (Orders $49+)' => 'Envío gratis EE. UU. (Pedidos $49+)',
                'Order Confirmation (Demo Checkout)' => 'Confirmación de pedido (Modo de prueba)',
                'Demo checkout is active while online payment (PayPal / Card) is being connected. You can complete a test order right away with no charge.' => 'El pago de prueba está activo mientras conectamos PayPal / tarjeta. Puedes probar el pedido sin ningún cargo.',
                "Thank you for testing {$site_name}! Your demo order has been recorded in the store admin." => "¡Gracias por probar {$site_name}! Tu pedido de prueba se ha registrado en el panel de la tienda.",
            ),

            'zh' => array(
                // Announcement bar & Header nav (v2.0.0 standalone + legacy)
                'Free Shipping on Orders Over $49 &nbsp;&middot;&nbsp; Curated Home Goods &amp; Everyday Finds' => '订单满 $49 自动免运费 &nbsp;&middot;&nbsp; 精选温馨家居与日常好物',
                'Free U.S. Shipping on Orders Over $49 &nbsp;&middot;&nbsp; Cozy Home Goods &amp; Celebration Finds' => '美国境内订单满 $49 免运费 &nbsp;&middot;&nbsp; 温馨家居小物与派对美学好物',
                'Cozy Home Goods & Celebration Finds' => '温馨家居好物与派对精选',
                'Cozy Home Goods &amp; Celebration Finds' => '温馨家居好物与派对精选',
                '>Cart<' => '>购物车<',
                '>Checkout<' => '>结账<',
                '>My account<' => '>我的账户<',
                '>Terms and Conditions<' => '>条款与条件<',
                'Free U.S. Shipping on Orders Over $49' => '美国境内订单满 $49 免运费',
                'Free Shipping on Orders Over $49' => '订单满 $49 自动免运费',
                '>Home<' => '>首页<',
                '>Shop<' => '>全部商品<',
                '>Photo Frames<' => '>玻璃相框<',
                '>Party &amp; Balloons<' => '>派对与气球<',
                '>Party & Balloons<' => '>派对与气球<',
                '>Baby &amp; Nursery<' => '>温馨母婴<',
                '>Baby & Nursery<' => '>温馨母婴<',
                '>Home Decor<' => '>家居摆件<',
                '>Cozy Storage<' => '>温馨收纳<',
                '>About<' => '>关于我们<',
                '>About Us<' => '>关于我们<',
                '>Contact<' => '>联系我们<',
                '>All Products<' => '>全部商品<',
                ">About {$site_name}<" => ">关于 {$site_name}<",
                '>Contact Us<' => '>联系我们<',
                '>Shipping &amp; Returns<' => '>配送与退换货<',
                '>Shipping &amp; Support<' => '>配送与客服<',
                '>Privacy Policy<' => '>隐私政策<',
                '>View Cart<' => '>查看购物车<',
                '>Customer Care<' => '>客户服务<',
                '>U.S. Delivery<' => '>美国配送<',

                // Standalone v2.0.0 Footer, Hero, Categories, Story, FAQ, CTA & Templates
                'Small touches that make home feel warmer. Thoughtfully curated home decor, gifts, and everyday essentials designed to bring calm and joy into your space.' => '用温柔小物，让家更有温度。为您用心精选家居摆件、贴心好礼与日常实用小物，为生活空间带去平静与欢喜。',
                'Tracked standard shipping with complimentary delivery on qualifying orders over $49.' => '标准快递全程物流追踪，单笔满 $49 自动享免运费配送。',
                'Questions about an order? Reach out anytime through our Contact page — we reply within 24 hours.' => '对订单有任何疑问？随时通过“联系我们”页面留言，我们将在 24 小时内回复。',
                'Warm little finds for everyday living.' => '温暖点亮日常生活的每一刻。',
                'Thoughtfully curated · Packed with care' => '用心严选 · 细致防摔包装',
                'Warm Home &amp; Everyday Goods' => '温馨家居与日常好物',
                'Discover curated glass photo frames, warm-toned celebration accents, hand-poured candles, and natural home organizers — thoughtfully selected for cozy everyday spaces and memorable moments.' => '精选定制玻璃相框、暖调派对装饰、手工陶瓷香薰蜡烛与天然桌面收纳 —— 为您打造温柔治愈的居家空间与难忘相聚时刻。',
                'Free shipping $49+' => '满 $49 免运费',
                'Thoughtful pieces for every room' => '点亮家里每一处的温柔好物',
                'Free Shipping' => '满额免运费',
                'Complimentary tracked delivery on qualifying orders over $49' => '单笔满 $49 自动享免费带追踪快递配送',
                'From daily desk calm to weekend celebrations, explore our four signature collections.' => '从静谧的日常书桌，到周末的温馨聚会，探索我们的四大精选系列。',
                'From daily desk calm to gentle nursery essentials, explore our four signature collections.' => '从静谧的日常书桌，到温柔贴心的母婴育儿小物，探索我们的四大精选系列。',
                'Quilted insulated wide-neck baby bottle sleeves with peek-a-boo scale windows.' => '宽口径奶瓶绗缝纯棉保温防摔套，带透明开窗刻度视窗与抽绳收口。',
                'Featured Showcase' => '精选单品展示',
                'Warm essentials for home &amp; nursery' => '居家与母婴精选好物',
                'Preview our curated demo pieces — replace photos, prices, and links anytime in the visual editor.' => '以下为精选示范单品预览 —— 你随时可在后台可视化编辑器中自由替换图片、价格与链接。',
                'New Arrival' => '新品上架',
                'Quilted Insulated Wide-Neck Baby Bottle Sleeve' => '宽口径奶瓶绗缝保温防摔套',
                'Thermal foil-lined cotton quilted bottle cover with a clear side scale window, drawstring top, and cushioned anti-drop protection for wide-neck glass bottles.' => '外层柔软绗缝纯棉印花、内层铝箔保温，侧面透明开窗随时看清剩余奶量刻度，顶部抽绳贴合防滑，呵护宽口径玻璃奶瓶防摔防烫。',
                'Scale Window' => '开窗刻度',
                'Thermal Foil' => '铝箔保温',
                'Anti-Drop' => '防摔防烫',
                'Hand-Poured Ceramic Scented Candle' => '手工斑点陶瓷杯香薰蜡烛',
                'Clean-burning natural soy wax candle in a speckled matte cream ceramic jar with notes of warm vanilla, white cedar, and sunlit linen.' => '天然植物大豆蜡手工灌注，复古斑点奶油白哑光陶瓷杯，散发温暖香草、白雪松与阳光亚麻清香。',
                '100% Soy Wax' => '100% 天然大豆蜡',
                '40h Burn' => '约 40 小时燃烧',
                'Woven Cotton Rope Storage Basket' => '奶油燕麦色棉绳编织收纳篮',
                'Soft two-tone cream and oatmeal cotton rope organizer ideal for nursery tables, rolled towels, bottles, and everyday bedside essentials.' => '温柔奶油与燕麦双拼纯棉绳收纳篮，柔软无硬边，适合摆放奶瓶、小毛巾与母婴日常用品。',
                'Soft Cotton' => '柔软纯棉',
                'Nursery Friendly' => '母婴安心适用',
                '>View Product<' => '>查看商品<',
                'Demo preview shown above — once you publish WooCommerce products, they will replace these sample cards automatically.' => '上方为示范商品预览 —— 在 WooCommerce 后台上架真实商品后，将自动替换为你的店铺商品。',
                'Crystal-clear glass frames made for desks, shelves &amp; thoughtful gifts.' => '清透玻璃相框，装点书桌、书架与心意好礼。',
                'Warm champagne &amp; cream celebration accents for tasteful gatherings.' => '香槟奶油色温馨派对点缀，让每一次相聚都温柔高级。',
                'Hand-poured ceramic candles and ribbed glass vases for cozy spaces.' => '手工陶瓷香薰蜡烛与竖纹玻璃花瓶，为家增添柔和氛围。',
                'Natural wood trays and woven cotton rope baskets for calm organization.' => '天然木质收纳托盘与纯棉绳编织收纳篮，让桌面清爽有序。',
                'Add your favorites right to your cart — simple checkout, transparent pricing, and tracked shipping.' => '心仪好物一键加入购物车 —— 透明定价、顺畅结账、全程物流追踪。',
                'We believe you do not need a major renovation to love coming home. A warm scent on the coffee table, a favorite photo framed in glass, or soft neutral accents for a gathering can instantly brighten the room.' => '我们始终相信，不需要大动干戈的装修，也能每天期待回到家。茶几上一缕柔和的香薰、玻璃相框里一张珍贵的合影、或是温柔低饱和的聚会点缀，就能瞬间点亮整个房间的心情。',
                'Every piece is carefully checked before shipping so it arrives looking just as warm in person as it does in the morning light.' => '每一件小物发出前都经过细致人工检查，让它送到您手中时和阳光下的照片一样温润动人。',
                'Boutique look and tactile materials crafted for everyday budgets.' => '买手店质感与温润材质，实在亲民的日常价格。',
                'Gift Ready' => '送礼体面省心',
                'Timeless neutral palettes that make housewarming and birthday gifting easy.' => '经典耐看的柔和中性配色，乔迁、生日送礼怎么搭都不出错。',
                'Have a question about an order? We reply to every message within 24 hours.' => '关于订单或选品有任何疑问，我们都会在 24 小时内真人回复。',
                'Everything customers need to know about shipping, packaging, custom orders, and returns.' => '关于物流配送、防摔包装、定制订单与 30 天退换货的常见说明。',
                'How much is standard shipping and how long does delivery take?' => '标准快递怎么收费？一般多久能送达？',
                'Orders are carefully packed within 2–3 business days. Qualifying orders over $49 automatically receive free standard shipping at checkout with full tracking updates.' => '常规订单将在 2–3 个工作日内细心打包发出。单笔满 $49 结账时自动免标准运费，并提供全程物流追踪。',
                'Are fragile items like glass and ceramics safely packed?' => '玻璃相框、陶瓷蜡烛等易碎品包装安全吗？',
                'Yes! Every fragile piece is individually cushioned inside protective packaging so it arrives intact and ready to display or gift.' => '非常安全！每件易碎品都采用独立加厚防震缓冲包装，确保完好送达，自用安心、送礼体面。',
                'What is your return and replacement policy?' => '退换货和破损补发政策是什么？',
                'Unused items in their original packaging can be returned within 30 days of delivery. If anything arrives damaged or imperfect, reach out with a quick photo and we will send a free replacement right away.' => '签收后 30 天内未拆封使用可申请退换货。万一运输途中出现破损或瑕疵，拍张照片发给我们即可第一时间免费补发新品。',
                'How can I contact customer support?' => '如何联系客服咨询问题？',
                'Simply send us a message through our Contact page with your order number and question. Our team replies to every message within 24 hours.' => '请直接通过“联系我们”页面附上您的订单号与问题留言，我们的客服团队会在 24 小时内回复。',
                'Explore our curated home decor, personalized gifts, and warm everyday essentials — free shipping on qualifying orders over $49.' => '浏览我们的温馨家居摆件、定制心意好礼与日常实用小物 —— 单笔满 $49 自动享免运费。',
                'on qualifying orders over $49' => '（单笔满 $49 自动享受）',
                '30-Day Easy Returns' => '30 天无忧退换',
                'with friendly customer support' => '，人工客服贴心响应',
                'Your featured products will appear here' => '您的精选商品将展示在这里',
                'Publish products in WooCommerce → Products and they will automatically display in this 3-column cozy showcase.' => '在后台“产品 → 添加新产品”上架商品后，这里将自动以三栏温馨卡片形式展示您的热卖好物。',
                'Add Your First Product' => '上架第一件商品',
                'Ready for your online store' => '您的独立站商城已准备就绪',
                'Install and activate the free WooCommerce plugin to display your products, shopping cart, and checkout right in this section.' => '在后台安装并启用免费的 WooCommerce 商城插件后，此处即可自动展示商品列表、购物车与结账功能。',
                'Install WooCommerce' => '去安装 WooCommerce',
                'Journal &amp; Stories' => '生活志与好物笔记',
                'Warm living ideas, styling notes, and updates from our shop.' => '温馨居家灵感、搭配笔记与店铺最新动态。',
                'No posts yet' => '暂时还没有文章',
                'New stories and guides will appear here once published.' => '发布新文章或选购指南后，将会自动显示在这里。',
                'Nothing here yet' => '这里暂时还是空的',
                'There are no items in this archive right now.' => '当前分类下还没有内容。',
                'No matching results' => '没有找到匹配的内容',
                'Try searching with a different keyword or browse our latest collection.' => '换一个关键词试试，或去逛逛我们的最新系列吧。',
                'This corner looks empty' => '这个角落暂时空空的',
                'The page you were looking for may have moved or no longer exists. Try searching below or head back home.' => '您访问的页面可能已移动或不存在。可以在下方搜索，或直接返回首页继续逛逛。',
                '>Back to Home<' => '>返回首页<',
                'Search products, guides, or pages...' => '搜索商品、指南或页面...',
                'Search the store...' => '搜索全站内容...',
                '>Search<' => '>搜索<',

                // Footer prose
                'Small touches that make home feel warmer. From personalized glass photo frames and party foil balloons to cozy candles and desk organizers — curated for everyday joy across the USA.' => '用温柔小物，让家更有温度。从定制玻璃相框、香槟色派对铝箔气球，到手工香薰蜡烛与桌面收纳，为美国家庭精选日常好物。',
                'Tracked shipping to all 50 U.S. states. Free standard shipping on orders over $49.' => '覆盖全美 50 州带追踪直邮，订单满 $49 自动免标准运费。',
                'Questions? Reach us anytime via our <a href="/contact/">Contact page</a> — we reply within 24 hours.' => '有任何疑问？随时通过<a href="/contact/">联系我们</a>留言，我们将在 24 小时内回复。',
                'Warm little finds for home &amp; celebration.' => '温暖点亮居家与每一次相聚。',
                'Currency: USD ($) &nbsp;&middot;&nbsp; Shipping across the United States' => '结算货币：美元 (USD $) &nbsp;&middot;&nbsp; 全美配送',

                // Homepage hero
                "{$site_name} &middot; Warm Home &amp; Celebration Goods" => "{$site_name} &middot; 温馨家居与派对小物",
                'Small touches that make home feel warmer.' => '点滴温柔小物，让家更有温度。',
                'Discover personalized glass photo frames, warm-toned foil balloons, hand-poured candles, and natural home organizers &mdash; thoughtfully curated for cozy everyday spaces and memorable moments across the U.S.' => '精选定制玻璃相框、暖调香槟铝箔气球、手工陶瓷香薰蜡烛与天然桌面收纳 &mdash; 为您打造温柔治愈的居家空间与难忘的相聚时刻，全美安心直邮。',
                '>Shop All Goods<' => '>逛逛全部好物<',
                '>Explore Categories<' => '>按分类浏览<',
                'Free U.S. shipping $49+' => '美国满 $49 包邮',
                'Gift-ready packaging' => '精致防摔礼盒包装',
                '30-day easy returns' => '30 天无忧退换',
                'Curated Cozy Finds' => '精选温馨好物',
                'Starting from $10 &middot; Ships nationwide' => '$10 起 &middot; 全美直邮',

                // Homepage trust strip
                'Free U.S. Shipping' => '全美满额包邮',
                'Complimentary tracked delivery on all orders over $49' => '单笔满 $49 自动享全美免费物流追踪配送',
                'Packed With Care' => '安心防摔包装',
                'Double-cushioned boxes so glass &amp; ceramics arrive safe' => '玻璃与陶瓷制品双层加厚缓冲，安全送达不碎裂',
                'Warm Aesthetic' => '柔和暖调美学',
                'Cohesive neutral tones that blend easily into any room' => '统一奶油与原木低饱和配色，轻松融入各种家居风格',
                '30-Day Returns' => '30 天无忧退换',
                'Simple exchanges &amp; friendly support within 24 hours' => '退换简单省心，24 小时内人工客服贴心回复',

                // Homepage categories section
                'Shop by Collection' => '按场景选购',
                'Curated for every corner' => '点亮家里的每一个角落',
                'From daily desk calm to weekend birthday celebrations, explore our four signature collections.' => '从静谧的日常书桌，到周末的温馨生日派对，探索我们的四大精选系列。',
                '>View Full Catalog<' => '>查看全部目录<',
                'Crystal-clear personalized glass frames for desks &amp; gifts.' => '清透定制玻璃相框，装点书桌与心意好礼。',
                'Champagne &amp; cream foil balloon sets for tasteful celebrations.' => '香槟奶油色铝箔气球套装，温柔高级的派对点缀。',
                'Soy ceramic candles and ribbed amber glass bud vases.' => '手工大豆蜡陶瓷香薰与暖琥珀色竖纹玻璃花瓶。',
                'Natural walnut valet trays and woven cotton rope baskets.' => '天然胡桃木收纳托盘与纯棉绳编织小收纳篮。',

                // Homepage featured products
                'Customer Favorites' => '人气精选',
                'Everyday cozy bestsellers' => '居家必备人气好物',
                'Add your favorites right to your cart &mdash; simple checkout, transparent pricing, and tracked U.S. shipping.' => '心仪好物一键加入购物车 &mdash; 透明定价、顺畅结账、全美带追踪配送。',

                // Homepage story
                'Our Philosophy' => '品牌理念',
                'Thoughtful little goods, never cluttered.' => '用心挑选的小物，恰到好处的温暖。',
                "We started {$site_name} with a simple belief: you don’t need an expensive renovation to love coming home. A warm scent on the coffee table, a favorite photo framed in glass, or soft neutral balloons for a family birthday can instantly brighten the room." => "创立 {$site_name} 的初衷很简单：您不需要昂贵的改造，也能每天期待回到家。茶几上一缕柔和的香薰、玻璃相框里一张珍贵的合影、或是生日那天一束温柔的香槟气球，就能瞬间点亮整个房间的心情。",
                '>Read Our Story<' => '>了解品牌故事<',
                "Why Shop With {$site_name}" => "为什么选择 {$site_name}",
                'Designed for effortless gifting &amp; cozy living' => '为轻松送礼与温暖生活而生',
                'Every piece is hand-checked before shipping so it arrives looking just as warm in person as it does in the morning light.' => '每一件小物发出前都经过人工细致检查，让它送到您手中时和阳光下的图片一样温润动人。',
                'Honest Pricing' => '实在亲民价',
                'Boutique look and tactile materials starting from just $10.' => '买手店质感与温润材质，仅需 $10 起即可拥有。',
                'Safe Delivery' => '稳妥防摔配送',
                'Extra protective wrapping for glass frames, vases, and ceramic jars.' => '为玻璃相框、花瓶与陶瓷杯提供额外加厚防震保护。',
                'Celebration Ready' => '派对氛围担当',
                'Reusable self-sealing foil balloons in muted aesthetic palettes.' => '高级柔和配色的自封口铝箔气球，可放气重复使用。',
                'Real Human Help' => '贴心人工客服',
                'Have a question about an order? We reply to every message within 24h.' => '关于订单或选品有任何问题，24 小时内真人回复。',

                // Homepage FAQ
                'Helpful Details' => '购物须知',
                'Frequently asked questions' => '常见问题解答',
                'Everything you need to know about shipping, foil balloons, custom frames, and returns.' => '关于美国运费、铝箔气球充气、相框传图定制与退换货的常见说明。',
                'How much is shipping within the United States?' => '美国境内运费怎么计算？',
                'Standard tracked U.S. shipping is a flat $5.99, and orders over $49 automatically qualify for Free U.S. Shipping at checkout. Most orders arrive within 7&ndash;12 business days with full tracking updates.' => '美国标准追踪运费统一为 $5.99；单笔订单满 $49 在结账时会自动免运费。绝大多数订单在 7&ndash;12 个工作日内送达，全程可查物流进度。',
                'Can the foil balloons be filled with regular air or helium?' => '铝箔气球可以用普通空气或氦气充气吗？',
                'Yes! Every balloon in our Champagne &amp; Cream Foil Balloon Set works with both helium (to float) and regular air (using the included straw). Each balloon features a self-sealing valve so you can gently deflate and reuse them.' => '都可以！套装里的每只气球既支持充氦气飘浮，也支持用附赠吸管吹入普通空气装饰墙面或桌面。自带自动封口设计，派对结束后可轻柔放气保存复用。',
                'How do I send my own photo for the Personalized Glass Photo Frame?' => '购买定制玻璃相框时，怎么发自己的照片？',
                'Simply pick your frame size, choose "Your Own Photo" on the product page, and complete checkout. Right after ordering, reply to your confirmation email (or message us on our Contact page with your Order ID) and attach your photo.' => '只需在商品页选好 4 寸或 6 寸，款式选择“使用自己的照片”并完成下单。下单后直接回复订单确认邮件（或在“联系我们”页面备注订单号）把照片发给我们即可定制印制。',
                'What if a glass or ceramic item arrives damaged?' => '如果玻璃相框或陶瓷蜡烛运输破损怎么办？',
                'We cushion every fragile item carefully, but if anything arrives cracked or imperfect, send us a quick photo within 30 days and we’ll ship a free replacement right away.' => '我们对所有易碎品都做了双层防摔加固；万一签收时出现破损，请在 30 天内拍张照片发给我们，我们会立即为您免费补发新品。',

                // Homepage bottom CTA
                'Ready to brighten your space?' => '准备好为家增添一份温暖了吗？',
                'Explore our cozy home decor, personalized glass frames, and warm celebration balloons &mdash; free U.S. shipping on orders over $49.' => '浏览我们的温馨家居小物、定制玻璃相框与奶油色派对气球 &mdash; 全美订单满 $49 包邮。',
                '>Browse the Shop<' => '>立即去逛逛<',

                // Product page perks & meta
                'Category:' => '分类：',
                'Categories:' => '分类：',
                'on orders over $49' => '（单笔满 $49 自动享受）',
                'Thoughtful Packaging' => '贴心礼盒防摔包装',
                '— gift-ready &amp; safely cushioned' => '— 自用安心，送礼体面',
                '30-Day Hassle-Free Returns' => '30 天无忧退换',
                'with friendly support' => '，售后响应迅速',

                // Shipping & Demo Payment labels
                'Standard U.S. Shipping (7–12 Business Days)' => '美国标准追踪配送（7–12 个工作日）',
                'Free U.S. Shipping (Orders $49+)' => '美国境内免运费（订单满 $49）',
                'Order Confirmation (Demo Checkout)' => '演示确认下单（测试模式）',
                'Demo checkout is active while online payment (PayPal / Card) is being connected. You can complete a test order right away with no charge.' => '当前为演示结账模式（正式收款 PayPal/信用卡接入前可自由体验完整下单流程，不会产生扣款）。',
                "Thank you for testing {$site_name}! Your demo order has been recorded in the store admin." => "感谢体验 {$site_name}！您的演示订单已记录在店铺后台。",
            ),
        ),
    );

    return $data;
}
