<?php
/** Analytics: business KPIs calculated from real WooCommerce orders. */
defined( 'ABSPATH' ) || exit;

/** Works out every KPI in one pass over the orders. */
function bv_kpis( $months = 6 ) {
	$start = new DateTime( 'first day of this month 00:00', wp_timezone() );
	$start->modify( '-' . ( $months - 1 ) . ' months' );
	$k = array(
		'orders' => 0, 'revenue' => 0, 'units' => 0, 'cancelled' => 0, 'all' => 0,
		'month' => array(), 'channel' => array_fill_keys( array_keys( bv_channels() ), 0 ),
		'channel_orders' => array_fill_keys( array_keys( bv_channels() ), 0 ), 'subject' => array(), 'books' => array(),
	);
	for ( $i = 0; $i < $months; $i++ ) {
		$k['month'][ ( clone $start )->modify( "+$i months" )->format( 'Y-m' ) ] = 0;
	}
	$customers = array();
	$subjects  = array();
	$orders    = wc_get_orders( array( 'limit' => -1, 'type' => 'shop_order', 'date_created' => '>=' . $start->getTimestamp() ) );
	foreach ( $orders as $o ) {
		if ( 'checkout-draft' === $o->get_status() ) {
			continue;
		}
		$k['all']++;
		if ( in_array( $o->get_status(), array( 'cancelled', 'failed', 'refunded' ), true ) ) {
			$k['cancelled']++;
			continue;
		}
		if ( ! in_array( $o->get_status(), array( 'processing', 'completed' ), true ) ) {
			continue; // Pending and on-hold orders are not sales yet.
		}
		$total = $o->get_total() - $o->get_total_refunded();
		$k['orders']++;
		$k['revenue'] += $total;
		$month = $o->get_date_created()->date( 'Y-m' );
		$k['month'][ $month ] = ( $k['month'][ $month ] ?? 0 ) + $total;
		$k['channel'][ bv_order_channel( $o ) ] += $total;
		$k['channel_orders'][ bv_order_channel( $o ) ]++;
		$email = strtolower( $o->get_billing_email() );
		if ( $email ) {
			$customers[ $email ] = ( $customers[ $email ] ?? 0 ) + 1;
		}
		foreach ( $o->get_items() as $item ) {
			$pid = $item->get_product_id();
			$qty = $item->get_quantity();
			$k['units'] += $qty;
			$k['books'][ $pid ] = ( $k['books'][ $pid ] ?? 0 ) + $qty;
			if ( ! isset( $subjects[ $pid ] ) ) {
				$names = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'names' ) );
				$subjects[ $pid ] = is_wp_error( $names ) || ! $names ? 'Other' : $names[0];
			}
			$k['subject'][ $subjects[ $pid ] ] = ( $k['subject'][ $subjects[ $pid ] ] ?? 0 ) + $item->get_total();
		}
	}
	arsort( $k['books'] );
	arsort( $k['subject'] );
	$k['customers']   = count( $customers );
	$k['aov']         = $k['orders'] ? $k['revenue'] / $k['orders'] : 0;
	$k['repeat_rate'] = $customers ? 100 * count( array_filter( $customers, fn( $n ) => $n > 1 ) ) / count( $customers ) : 0;
	$k['cancel_rate'] = $k['all'] ? 100 * $k['cancelled'] / $k['all'] : 0;
	return $k;
}

/** Books with 5 or fewer copies left, including each format of a book. */
function bv_low_stock( $limit = 5 ) {
	$low = array();
	foreach ( wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'type' => array( 'simple', 'variation' ) ) ) as $p ) {
		if ( $p->managing_stock() && $p->get_stock_quantity() <= $limit ) {
			$low[ $p->get_name() ] = $p->get_stock_quantity();
		}
	}
	asort( $low );
	return $low;
}

function bv_rs( $n ) {
	return 'Rs ' . number_format( $n );
}

/** Horizontal bars: one colour, because the bar length already shows the size. */
function bv_bars( $title, $data, $format ) {
	$max = max( array_merge( array( 1 ), array_values( $data ) ) );
	echo '<div class="bv-card"><h2>' . esc_html( $title ) . '</h2>';
	foreach ( $data as $label => $value ) {
		printf( '<div class="bv-bar" title="%1$s: %2$s"><span>%1$s</span><i><b style="width:%3$.1f%%"></b></i><em>%2$s</em></div>', esc_attr( $label ), esc_attr( $format( $value ) ), 100 * $value / $max );
	}
	echo '</div>';
}

/** Monthly revenue as an SVG column chart. */
function bv_columns( $data ) {
	$max  = max( array_merge( array( 1 ), array_values( $data ) ) );
	$step = pow( 10, floor( log10( $max ) ) ) / 2;
	$top  = ceil( $max / $step ) * $step;
	$w    = 620 / max( 1, count( $data ) );
	echo '<div class="bv-card bv-wide"><h2>Revenue by month (Rs)</h2><svg viewBox="0 0 700 240" role="img" aria-label="Revenue by month">';
	for ( $i = 0; $i <= 4; $i++ ) {
		$y = 200 - 45 * $i;
		printf( '<line x1="60" x2="690" y1="%1$d" y2="%1$d" stroke="#e6e6e6"/><text x="52" y="%2$d" text-anchor="end">%3$s</text>', $y, $y + 4, esc_html( number_format( $top * $i / 4 / 1000, 1 ) . 'k' ) );
	}
	$i = 0;
	foreach ( $data as $month => $value ) {
		$h     = 180 * $value / $top;
		$x     = 65 + $i++ * $w + $w * 0.28;
		$bw    = $w * 0.44;
		$r     = min( 4, $h );
		$label = date_i18n( 'M Y', strtotime( "$month-01" ) );
		printf(
			'<path d="M%1$.1f 200V%2$.1fq0-%5$.1f %5$.1f-%5$.1fH%3$.1fq%5$.1f 0 %5$.1f %5$.1fV200z" fill="#257de0"><title>%6$s: %7$s</title></path><text x="%4$.1f" y="220" text-anchor="middle">%6$s</text><text class="v" x="%4$.1f" y="%8$.1f" text-anchor="middle">%9$s</text>',
			$x, 200 - $h + $r, $x + $bw - $r, $x + $bw / 2, $r, esc_html( $label ), esc_html( bv_rs( $value ) ), 194 - $h, esc_html( number_format( $value / 1000, 1 ) . 'k' )
		);
	}
	echo '</svg></div>';
}

add_action( 'admin_menu', function () {
	add_menu_page( 'BookVerse KPIs', 'BookVerse KPIs', 'view_woocommerce_reports', 'bv-kpis', 'bv_kpi_page', 'dashicons-chart-bar', 56 );
} );

function bv_kpi_page() {
	if ( ! current_user_can( 'view_woocommerce_reports' ) ) {
		wp_die( 'You are not allowed to view this page.' );
	}
	$k     = bv_kpis();
	$low   = bv_low_stock();
	$tiles = array(
		'Revenue'             => array( bv_rs( $k['revenue'] ), 'Processing and completed orders' ),
		'Orders'              => array( number_format( $k['orders'] ), 'Paid or accepted' ),
		'Average order value' => array( bv_rs( $k['aov'] ), 'Revenue ÷ orders' ),
		'Books sold'          => array( number_format( $k['units'] ), 'Total copies' ),
		'Repeat customers'    => array( number_format( $k['repeat_rate'], 1 ) . '%', 'Customers with 2+ orders' ),
		'Cancellation rate'   => array( number_format( $k['cancel_rate'], 1 ) . '%', 'Cancelled, failed or refunded' ),
	);
	$books = array();
	foreach ( array_slice( $k['books'], 0, 6, true ) as $id => $n ) {
		$books[ get_the_title( $id ) ] = $n;
	}
	$channels = array();
	foreach ( bv_channels() as $key => $name ) {
		$channels[ $name . ' (' . $k['channel_orders'][ $key ] . ' orders)' ] = $k['channel'][ $key ];
	}
	?>
	<style>
	.bv-kpi{max-width:1180px;color:#191919}.bv-tiles,.bv-grid{display:grid;gap:14px;margin:14px 0}.bv-tiles{grid-template-columns:repeat(6,1fr)}.bv-grid{grid-template-columns:1fr 1fr}
	.bv-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:14px 16px}.bv-wide{grid-column:1/-1}.bv-card h2{font-size:14px;margin:0 0 12px}
	.bv-tiles strong{display:block;font-size:22px;line-height:1.4}.bv-tiles small{color:#666}.bv-card text{font-size:11px;fill:#666}.bv-card text.v{fill:#191919;font-weight:600}
	.bv-bar{display:grid;grid-template-columns:180px 1fr 86px;gap:10px;align-items:center;margin:9px 0}.bv-bar i{height:14px}.bv-bar b{display:block;height:100%;background:#257de0;border-radius:0 4px 4px 0}.bv-bar em{font-style:normal;font-weight:600}
	@media(max-width:1000px){.bv-tiles{grid-template-columns:repeat(2,1fr)}.bv-grid{grid-template-columns:1fr}}
	</style>
	<div class="wrap bv-kpi"><h1>BookVerse business KPIs</h1><p>Last 6 months, all sales channels.</p>
	<div class="bv-tiles">
	<?php foreach ( $tiles as $name => $t ) : ?>
		<div class="bv-card"><?php echo esc_html( $name ); ?><strong><?php echo esc_html( $t[0] ); ?></strong><small><?php echo esc_html( $t[1] ); ?></small></div>
	<?php endforeach; ?>
	</div><div class="bv-grid">
	<?php
	bv_columns( $k['month'] );
	bv_bars( 'Revenue by sales channel', $channels, 'bv_rs' );
	bv_bars( 'Book sales by subject (before delivery)', $k['subject'], 'bv_rs' );
	bv_bars( 'Best-selling books (copies)', $books, 'number_format' );
	echo '<div class="bv-card"><h2>Low stock (5 or fewer)</h2>';
	if ( ! $low ) {
		echo '<p>All books are well stocked.</p>';
	} else {
		echo '<table class="widefat striped"><thead><tr><th>Book</th><th>Copies left</th></tr></thead><tbody>';
		foreach ( $low as $name => $qty ) {
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . ( $qty > 0 ? (int) $qty : 'Out of stock' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div></div></div>';
}
