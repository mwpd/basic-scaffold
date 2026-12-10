<?php
use MWPD\BasicScaffold\Infrastructure\TemplateScope;
use MWPD\BasicScaffold\Tests\Fixture\View\Greeting;

/** @var TemplateScope&Greeting $this */
?>
<p>Greeting: <?= $this->greeting( 'outer' ) ?></p>
<p>Prop: <?= $this->some_value ?></p>
<?php
/** @var string $raw_tag */
$raw_tag = $this->raw( 'raw_tag' );
?>
<p>Raw: <?= $raw_tag ?></p>
<?= $this->render_partial( 'tests/php/Fixture/views/plugin/partial' ) ?>
