<?php

namespace App\Livewire;

use App\Domain\SkippedFiles;
use Closure;
use Flux\Flux;
use Livewire\Component;
use Livewire\ComponentHook;

/**
 * Shows a toast in the editor when a request skips the file of a page or a tag.
 *
 * Every action that regenerates the site reads all the files again, so a file is
 * only notified once until the user opens another screen of the editor.
 */
class NotifySkippedFiles extends ComponentHook
{
    private const string NOTIFIED = 'skipped_files.notified';

    private const string PENDING = 'skipped_files.pending';

    private const int TOAST_DURATION_IN_MILLISECONDS = 10_000;

    private bool $isMountingInsideAnother = false;

    public function mount(array $params, Component|false|null $parent = null): void
    {
        if ($parent) {
            $this->isMountingInsideAnother = true;

            return;
        }

        session()->forget(self::NOTIFIED);
    }

    public function render(): Closure
    {
        return function (): void {
            // The parent notifies what it read before mounting this component.
            if ($this->isMountingInsideAnother) {
                return;
            }

            $skipped = [...session()->pull(self::PENDING, []), ...app(SkippedFiles::class)->pull()];
            $notified = session(self::NOTIFIED, []);
            $new = array_diff_assoc($skipped, $notified);

            if ($new === []) {
                return;
            }

            session()->put(self::NOTIFIED, [...$notified, ...$new]);

            $this->notify($new);
        };
    }

    /**
     * Keep what was not notified, because the component redirected instead of rendering, for the next screen.
     */
    public function dehydrate(): void
    {
        if ($this->isMountingInsideAnother) {
            return;
        }

        $skipped = app(SkippedFiles::class)->pull();

        if ($skipped !== []) {
            session()->put(self::PENDING, $skipped);
        }
    }

    /**
     * @param  non-empty-array<string, string>  $skipped
     */
    private function notify(array $skipped): void
    {
        $filePaths = array_keys($skipped);

        [$heading, $text] = count($skipped) === 1
            ? ["Error in $filePaths[0]", "The file was skipped. {$skipped[$filePaths[0]]}"]
            : ['Errors in '.count($skipped).' files', 'These files were skipped: '.implode(', ', $filePaths)];

        Flux::toast($text, heading: $heading, duration: self::TOAST_DURATION_IN_MILLISECONDS, variant: 'danger');
    }
}
