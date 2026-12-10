<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

<?php foreach ($uses as $use) { ?>
use <?= $use ?>;
<?php } ?>

<?php if (null !== $attribute) { ?>
<?= $attribute ?>

<?php } ?>
final readonly class <?= $class_name ?>

{
    public function __construct(
<?php foreach ($services as $name => $service) { ?>
        private <?= $service ?> $<?= $name ?>,
<?php } ?>
    ) {
    }
<?php foreach ($methods as $method) { ?>

<?php if (null !== $method['doc']) { ?>
    /**
     * <?= $method['doc'] ?>

     */
<?php } ?>
<?php if (null !== $method['attribute']) { ?>
    <?= $method['attribute'] ?>

<?php } ?>
    public function <?= $method['name'] ?>(<?= $method['parameters'] ?>): <?= $method['return'] ?>

    {
<?= preg_replace('/^(?=.)/m', '        ', $method['body']) ?>

    }
<?php } ?>
}
