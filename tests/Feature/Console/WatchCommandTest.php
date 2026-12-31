<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Symfony\Component\Console\Output\BufferedOutput;

beforeEach(function () {
    initializeSite();

    Process::preventStrayProcesses();
});

/**
 * Run the watcher, which never ends by itself, calling one of the given closures on each poll.
 */
function watchDuring(Closure ...$polls): string
{
    Sleep::fake();
    Sleep::whenFakingSleep(function () use (&$polls) {
        $poll = array_shift($polls) ?? throw new LogicException('No polls left');

        $poll();
    });

    $output = new BufferedOutput;

    expect(fn () => app(Kernel::class)->call('pluma:watch', [], $output))
        ->toThrow(LogicException::class, 'No polls left');

    return $output->fetch();
}

test('regenerates the site once when a file changes', function () {
    Process::fake();

    $output = watchDuring(
        fn () => disk()->put('resources/styles.css', 'body { color: rebeccapurple }'),
        fn () => null,
        fn () => null,
    );

    Process::assertRanTimes(fn ($process) => $process->command[2] === 'pluma:generate', 1);
    expect($output)->toContain('Site regenerated.');
});

test('does not regenerate the site when nothing changes', function () {
    Process::fake();

    watchDuring(fn () => null, fn () => null);

    Process::assertNothingRan();
});

test('shows the error and keeps watching when the site cannot be regenerated', function () {
    Process::fake([
        '*' => Process::sequence()
            ->push(Process::result(errorOutput: 'Undefined variable $titel', exitCode: 1))
            ->push(Process::result()),
    ]);

    $output = watchDuring(
        fn () => disk()->put('views/page.blade.php', '{{ $titel }}'),
        fn () => null,
        fn () => disk()->put('views/page.blade.php', '{{ $page->title }}'),
        fn () => null,
    );

    expect($output)->toContain('Undefined variable $titel', 'Site regenerated.');
});

test('shows the warnings of the site generation', function () {
    Process::fake(['*' => Process::result(errorOutput: 'Warning: skipped pages/broken.md.')]);

    $output = watchDuring(
        fn () => disk()->put('resources/styles.css', 'body { color: rebeccapurple }'),
        fn () => null,
    );

    expect($output)->toContain('skipped pages/broken.md.', 'Site regenerated.');
});
