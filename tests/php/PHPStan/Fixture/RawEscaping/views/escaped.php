<?php

echo esc_html( $this->raw( 'x' ) );
echo $this->plugin;
$value = $this->raw( 'x' );
echo esc_attr( $value );
echo esc_html( 'prefix ' . strtoupper( $value ) );
echo 'prefix ' . esc_html( $value );
echo esc_html( $value->title );
echo esc_url( $value ), esc_js( $value ), esc_textarea( $value ), esc_xml( $value );
echo wp_kses( $value, [] ), wp_kses_post( $value ), wp_kses_data( $value );
echo absint( $value ), intval( $value );
print \ESC_HTML( $this->RAW( 'x' ) );
?>
<?= esc_html( $value ) ?>
<?php
// Calls on another object are outside raw() taint tracking unless tainted.
echo $other->raw( 'x' );
// Escaping a raw value or function call clears taint for the new variable.
$safe_copy = esc_html( $value );
echo $safe_copy;
$safe_title = esc_html( get_the_title() );
echo $safe_title;
echo esc_html( get_the_title() );
// Tainted values used only in a ternary condition do not print unescaped data.
echo $value === 'active' ? 'is-active' : '';
// Escaping foreach variables derived from raw() passes.
foreach ( $this->raw( 'items' ) as $item_key => $item_value ) {
	echo esc_html( (string) $item_key ), esc_html( $item_value );
}
// Presenter calls and partials on $this are escaped by TemplateScope.
echo $this->title();
echo $this->render_partial( 'partial', [ 'raw' => $value ] );
$render = function () {
	$local = $this->raw( 'x' );
	echo esc_html( $local );
};
// Locals in a closure do not become raw variables in the including template.
$local = 'safe';
echo $local;
