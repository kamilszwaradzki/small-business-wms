<?php

declare(strict_types=1);

namespace App\Identity\UI\Console;

use App\Identity\Application\CreateUser;
use App\Identity\Application\CreateUserHandler;
use App\Identity\Application\PasswordTooShort;
use App\Identity\Application\UserAlreadyExists;
use App\Identity\Domain\Model\Role;
use App\Shared\Domain\Model\Email;
use App\Shared\Domain\Model\InvalidEmail;
use App\Shared\Domain\Model\UserId;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('app:user:create')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private CreateUserHandler $handler,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        parent::configure();
        $this->addOption('role', null, InputOption::VALUE_REQUIRED, 'Role for created user', 'warehouse');
        $this->addArgument('email', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        if (!$input->isInteractive()) {
            $io->error('Input is not interactive.');

            return self::FAILURE;
        }

        $role = match ($input->getOption('role')) {
            'warehouse' => Role::WAREHOUSE,
            'admin' => Role::ADMIN,
            default => null,
        };

        if (null === $role) {
            $io->error('Wrong role passed.');

            return self::FAILURE;
        }

        $email = $input->getArgument('email');
        if (empty($email)) {
            $io->error('Email argument cannot be empty.');

            return self::FAILURE;
        }

        try {
            $pw = $io->askHidden('Pass your password:');
            $pw2 = $io->askHidden('Confirm your password:');
            if (empty($pw) || $pw !== $pw2) {
                $io->error('Wrong password.');

                return self::FAILURE;
            }
            ($this->handler)(new CreateUser(UserId::generate(), new Email($email), $pw, $role));
        } catch (UserAlreadyExists|PasswordTooShort|InvalidEmail $e) {
            $io->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
