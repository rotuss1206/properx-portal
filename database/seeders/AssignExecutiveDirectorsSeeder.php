<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Runs app:assign-executive-director from the platform's seed step
 * (`seed AssignExecutiveDirectorsSeeder <run-id>`), the only way to run it in the container. The people
 * come from config (portal.assign_executive_directors: ASSIGN_EXECUTIVE_DIRECTORS), never the
 * environment directly: config is cached at container start. With the setting absent they are the
 * client's three Executive Directors (the default in config/portal.php); set but empty, nobody.
 *
 * Each person is "email:Full Name"; semicolons separate people. The name is needed only when the account
 * does not exist yet (it is created and gets the set-password email). Any exit code but 0 (nobody listed,
 * an invalid email, a missing name, a member's account) throws, so the run reports failed. Safe to
 * repeat: someone who already has the role is left as they are and gets no second email. It never revokes.
 */
class AssignExecutiveDirectorsSeeder extends Seeder
{
    public function run(): void
    {
        $people = self::people((string) config('portal.assign_executive_directors'));

        if ($people === []) {
            throw new RuntimeException('Nobody listed. Set ASSIGN_EXECUTIVE_DIRECTORS to "email:Full Name; email:Full Name".');
        }

        foreach ($people as $person) {
            $arguments = ['email' => $person['email'], '--force' => true];

            if ($person['name'] !== '') {
                $arguments['--name'] = $person['name'];
            }

            if ($this->command !== null) {
                // Through db:seed: write to its console (see PurgeTestDataSeeder).
                $code = $this->command->call('app:assign-executive-director', $arguments);
                $output = '';
            } else {
                $code = Artisan::call('app:assign-executive-director', $arguments);
                $output = Artisan::output();
            }

            if ($code !== 0) {
                // The position, not the address: the message ends up in logs.
                throw new RuntimeException(sprintf(
                    'app:assign-executive-director failed for person %d of %d (exit code %d). Check ASSIGN_EXECUTIVE_DIRECTORS.%s',
                    $person['position'],
                    count($people),
                    $code,
                    is_string($output) && $output !== '' ? "\n".$output : '',
                ));
            }
        }
    }

    /**
     * "a@x.com:Ann Lee; b@x.com" → [['email' => 'a@x.com', 'name' => 'Ann Lee', 'position' => 1], ...].
     * Semicolons or line breaks separate people; blanks are dropped; a repeated email counts once.
     *
     * @return list<array{email: string, name: string, position: int}>
     */
    public static function people(string $list): array
    {
        $people = [];

        foreach (preg_split('/[;\r\n]+/', $list) ?: [] as $entry) {
            [$email, $name] = array_map('trim', explode(':', $entry, 2) + [1 => '']);
            $email = strtolower($email);

            if ($email !== '' && ! isset($people[$email])) {
                $people[$email] = ['email' => $email, 'name' => $name, 'position' => count($people) + 1];
            }
        }

        return array_values($people);
    }
}
