<?= "<?php\n" ?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use Ostrel\Attribute\Get;
<?php if (!$invokable) { ?>
use Symfony\Component\Routing\Attribute\Route;
<?php } ?>

#[<?= $invokable ? 'Get' : 'Route' ?>('<?= $path ?>')]
final class <?= $class_name ?>

{
    /**
     * @return array{message: string}
     */
<?php if (!$invokable) { ?>
    #[Get('')]
<?php } ?>
    public function <?= $invokable ? '__invoke' : 'index' ?>(): array
    {
        return ['message' => 'Edit <?= $relative_path ?>'];
    }
}
