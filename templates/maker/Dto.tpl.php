<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

<?php foreach ($uses as $use) { ?>
use <?= $use ?>;
<?php } ?>
<?= [] !== $uses ? "\n" : '' ?>
<?php if (null !== $attribute) { ?>
<?= $attribute ?>

<?php } ?>
<?php if ($partial) { ?>
final class <?= $class_name ?>

{
<?php foreach ($properties as $i => $property) { ?>
<?= 0 !== $i ? "\n" : '' ?>
<?php if (null !== $property['doc']) { ?>
    /** @var <?= $property['doc'] ?> */
<?php } ?>
<?php foreach ($property['constraints'] as $constraint) { ?>
    #[Assert\<?= $constraint ?>]
<?php } ?>
    public <?= $property['type'] ?> $<?= $property['name'] ?>;
<?php } ?>
}
<?php } else { ?>
final readonly class <?= $class_name ?>

{
<?php $documented = array_filter($properties, static fn (array $property): bool => null !== $property['doc']); ?>
<?php if ([] !== $documented) { ?>
    /**
<?php foreach ($documented as $property) { ?>
     * @param <?= $property['doc'] ?> $<?= $property['name'] ?>

<?php } ?>
     */
<?php } ?>
    public function __construct(
<?php foreach ($properties as $property) { ?>
<?php foreach ($property['constraints'] as $constraint) { ?>
        #[Assert\<?= $constraint ?>]
<?php } ?>
        public <?= $property['type'] ?> $<?= $property['name'] ?><?= $property['optional'] ? ' = null' : '' ?>,
<?php } ?>
    ) {
    }
}
<?php } ?>
