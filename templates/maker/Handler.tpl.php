<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

<?php foreach ($uses as $use) { ?>
use <?= $use ?>;
<?php } ?>

final readonly class <?= $class_name ?>

{
<?php $path = implode('', array_map(static fn (string $variable): string => 'string $'.$variable.', ', $variables)); ?>
<?php if ($list) { ?>
    /**
     * @return Page<mixed>
     */
    public function __invoke(<?= $path ?>Pagination $pagination, #[MapFilter] ?<?= $dto ?> $filter = null): Page
    {
        // TODO: search the items, and return output DTOs
        return new Page([], $pagination, 0);
    }
<?php } else { ?>
    public function __invoke(<?= $path ?>#[MapRequestPayload] <?= $dto ?> $input): void
    {
        // TODO: use the input, and return an output DTO
    }
<?php } ?>
}
