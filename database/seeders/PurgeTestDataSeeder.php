<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

/**
 * Runs app:purge-test-data from the platform's seed step (`seed PurgeTestDataSeeder <run-id>`), the only
 * way to run it in the container. The selection comes from config (portal.purge: PURGE_TEST_DATA_EMAILS,
 * PURGE_TEST_DATA_DEMO, PURGE_TEST_DATA_FORCE), never the environment directly: config is cached at container start.
 *
 * A dry run unless force. Any exit code but 0 (nothing selected, an invalid email, every Executive
 * Director selected) throws, so the run reports failed. Safe to repeat: once the accounts are gone the
 * command reports "Nothing to remove." and succeeds.
 */
class PurgeTestDataSeeder extends Seeder
{
    public function run(): void
    {
        $options = [];

        $emails = self::emails((string) config('portal.purge.emails'));
        if ($emails !== []) {
            $options['--email'] = $emails;
        }

        if (config('portal.purge.demo') === true) {
            $options['--demo'] = true;
        }

        if (config('portal.purge.force') === true) {
            $options['--force'] = true;
        }

        if ($this->command !== null) {
            // Through db:seed: write to its console. Artisan::call with that output would replace the
            // application's last-output buffer, and db:seed's caller would read back nothing.
            $code = $this->command->call('app:purge-test-data', $options);
            $output = '';
        } else {
            // Run without a console (tests): keep the command's output visible in the exception.
            $code = Artisan::call('app:purge-test-data', $options);
            $output = Artisan::output();
        }

        if ($code !== 0) {
            throw new RuntimeException(sprintf(
                'app:purge-test-data failed (exit code %d). Check PURGE_TEST_DATA_EMAILS / PURGE_TEST_DATA_DEMO.%s',
                $code,
                is_string($output) && $output !== '' ? "\n".$output : '',
            ));
        }
    }

    /**
     * "a@x.com, b@x.com" → ['a@x.com', 'b@x.com']. Commas, semicolons or whitespace separate; blanks dropped.
     *
     * @return list<string>
     */
    public static function emails(string $list): array
    {
        return array_values(array_unique(array_filter(
            preg_split('/[\s,;]+/', $list) ?: [],
            fn (string $email) => $email !== '',
        )));
    }
}
