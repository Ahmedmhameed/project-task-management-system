<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Generates a large, reproducible dataset for query plan measurement.
 *
 * Not called from DatabaseSeeder. Run explicitly:
 *   php artisan db:seed --class=LargeDatasetSeeder
 *
 * Size is controlled by LARGE_USERS, LARGE_PROJECTS_PER_USER and
 * LARGE_TASKS_PER_PROJECT (defaults: 100 / 10 / 100 = about 100,000 tasks).
 */
class LargeDatasetSeeder extends Seeder
{
    private const CHUNK = 1000;

    /** Exact strings validated by StoreTaskRequest and the API. */
    private const STATUSES = ['Pending', 'In Progress', 'Completed'];

    public function run(): void
    {
        mt_srand(42);

        $users = (int) env('LARGE_USERS', 100);
        $projectsPerUser = (int) env('LARGE_PROJECTS_PER_USER', 10);
        $tasksPerProject = (int) env('LARGE_TASKS_PER_PROJECT', 100);

        $now = time();
        $twoYears = 2 * 365 * 86400;
        $password = Hash::make('password');

        DB::disableQueryLog();

        // Users
        $rows = [];
        for ($u = 1; $u <= $users; $u++) {
            $created = $this->stamp($now - mt_rand(0, $twoYears));
            $rows[] = [
                'name' => "Load User {$u}",
                'email' => "load-user-{$u}@example.test",
                'password' => $password,
                'created_at' => $created,
                'updated_at' => $created,
            ];
        }
        $this->insertChunked('users', $rows);
        $userIds = DB::table('users')->where('email', 'like', 'load-user-%@example.test')->orderBy('id')->pluck('id');

        // Projects
        $rows = [];
        foreach ($userIds as $userId) {
            for ($p = 1; $p <= $projectsPerUser; $p++) {
                $created = $this->stamp($now - mt_rand(0, $twoYears));
                $rows[] = [
                    'user_id' => $userId,
                    'name' => "Project {$userId}-{$p}",
                    'description' => "Generated project {$p} for user {$userId}",
                    'created_at' => $created,
                    'updated_at' => $created,
                ];
            }
        }
        $this->insertChunked('projects', $rows);
        $projectIds = DB::table('projects')->whereIn('user_id', $userIds)->orderBy('id')->pluck('id');

        // Tasks (no factories, batches of CHUNK)
        $batch = [];
        foreach ($projectIds as $projectId) {
            for ($t = 1; $t <= $tasksPerProject; $t++) {
                $roll = mt_rand(1, 100);
                $status = $roll <= 40 ? self::STATUSES[0] : ($roll <= 70 ? self::STATUSES[1] : self::STATUSES[2]);

                // ~10% without a due date, otherwise within +/-182 days of today (365-day spread).
                $due = mt_rand(1, 100) <= 10
                    ? null
                    : $this->stamp($now + mt_rand(-182, 182) * 86400, 'Y-m-d');

                $created = $this->stamp($now - mt_rand(0, $twoYears));

                $batch[] = [
                    'title' => "Task {$projectId}-{$t}",
                    'description' => mt_rand(1, 100) <= 70 ? "Generated task {$t} of project {$projectId}" : null,
                    'status' => $status,
                    'due_date' => $due,
                    // project_id is nullable in the schema; ~1% orphan tasks.
                    'project_id' => mt_rand(1, 100) === 1 ? null : $projectId,
                    'created_at' => $created,
                    'updated_at' => $created,
                ];

                if (count($batch) >= self::CHUNK) {
                    DB::table('tasks')->insert($batch);
                    $batch = [];
                }
            }
        }
        if ($batch) {
            DB::table('tasks')->insert($batch);
        }

        $this->printCounts();
    }

    /**
     * The only place that formats dates: always UTC, independent of the app or PHP timezone.
     */
    public function stamp(int $timestamp, string $format = 'Y-m-d H:i:s'): string
    {
        return Carbon::createFromTimestampUTC($timestamp)->format($format);
    }

    private function insertChunked(string $table, array $rows): void
    {
        foreach (array_chunk($rows, self::CHUNK) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    private function printCounts(): void
    {
        $this->command?->info('users:    '.DB::table('users')->count());
        $this->command?->info('projects: '.DB::table('projects')->count());
        $this->command?->info('tasks:    '.DB::table('tasks')->count());
        foreach (DB::table('tasks')->select('status', DB::raw('count(*) as c'))->groupBy('status')->get() as $row) {
            $this->command?->info("  {$row->status}: {$row->c}");
        }
        $this->command?->info('  null due_date:   '.DB::table('tasks')->whereNull('due_date')->count());
        $this->command?->info('  null project_id: '.DB::table('tasks')->whereNull('project_id')->count());
    }
}
