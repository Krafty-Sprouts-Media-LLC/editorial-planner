<?php

/**
 * Editorial Planner on a real Teme: who may plan what, moving days, notes, stages, privacy and its screens.
 *
 * @package EditorialPlanner
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use App\Domain\Contents\Operations\ChangeVisibility;
use App\Domain\Contents\Operations\Input\ChangeVisibilityInput;
use App\Domain\Contents\Operations\Input\PublishRevisionInput;
use App\Domain\Contents\Operations\Input\SaveDraftInput;
use App\Domain\Contents\Operations\Input\SchedulePublicationInput;
use App\Domain\Contents\Operations\PublishRevision;
use App\Domain\Contents\Operations\SaveDraft;
use App\Domain\Contents\Operations\SchedulePublication;
use App\Domain\Hooks\HookDispatcher;
use App\Domain\Notices\NoticeRegistry;
use App\Domain\Plugins\LoadedPlugins;
use App\Domain\Plugins\PluginLoader;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use KraftySprouts\EditorialPlanner\NotesHolder;
use KraftySprouts\EditorialPlanner\Planner;
use KraftySprouts\EditorialPlanner\Refused;
use KraftySprouts\EditorialPlanner\Store;
use Teme\Contracts\Content\ContentReader;
use Teme\Contracts\Content\ContentWriter;
use Teme\Contracts\Content\ItemRef;
use Teme\Contracts\Content\ItemSnapshot;
use Teme\Contracts\Notices\Notices;
use Teme\Contracts\People\PeopleReader;
use Teme\Contracts\Privacy\CollectPersonalDataHolders;
use Teme\Contracts\Privacy\PersonalDataSubject;
use Teme\Contracts\Site\SiteInfo;
use Teme\Testing\Person;
use Teme\Testing\TemeTestCase;

uses(TemeTestCase::class);

beforeEach(function (): void {
    $this->plugin = $this->plugin(dirname(__DIR__))->enable();
    // The kit builds the plugin before its notices are on record; a site's next request builds it again.
    $this->restart = function (): void {
        app()->instance(LoadedPlugins::class, new LoadedPlugins);
        app(PluginLoader::class)->load();
    };
    app()->forgetScopedInstances();
    ($this->restart)();
    $this->editor = $this->person('editor');
    $this->author = $this->person('author');

    // Each person has a browser of their own: Teme signs out a session that changes hands.
    $this->as = fn (Person $who) => $this->flushSession()->actingAs(User::query()->findOrFail($who->id));
    $this->act = function (Person $who, string $action, array $input): array {
        return ($this->as)($who)->postJson("/admin/plugin/editorial-planner/page/planner/actions/{$action}", ['input' => $input])->assertOk()->json();
    };
    $this->manage = fn (Person $who, string $action, array $input) => ($this->as)($who)->postJson("/admin/plugin/editorial-planner/page/statuses/actions/{$action}", ['input' => $input]);
    $this->labels = fn (): array => DB::table('editorial_planner_statuses')->orderBy('position')->pluck('label')->all();
    $this->items = function (Person $who, string $query = ''): array {
        $items = [];
        ($this->as)($who)->get('/admin/plugin/editorial-planner/page/planner'.$query)->assertOk()->assertInertia(function (AssertableInertia $page) use (&$items): void {
            $page->where('failed', false);
            $items = collect($page->toArray()['props']['data']['items'])->keyBy('id')->all();
        });

        return $items;
    };
});

it('plans a draft for a day without scheduling it', function (): void {
    $item = $this->draft('Spring guide', by: $this->editor);

    expect(($this->act)($this->editor, 'move', ['item' => $item->id, 'day' => '2099-03-04'])['accepted'])->toBeTrue()
        ->and(($this->items)($this->editor)[$item->id])->toMatchArray(['status' => 'draft', 'day' => '2099-03-04', 'at' => null])
        ->and(DB::table('contents')->where('id', $item->id)->value('scheduled_for'))->toBeNull();
});

it('moves a scheduled article to another day and keeps its time', function (): void {
    $item = $this->draft('Launch', by: $this->editor);
    $revision = (string) DB::table('contents')->where('id', $item->id)->value('working_revision_id');
    app(SchedulePublication::class)->execute(new SchedulePublicationInput(contentId: $item->id, revisionId: $revision, action: 'publish', runAt: '2099-03-04T09:30:00Z', actorId: (string) $this->editor->id));
    $before = ($this->items)($this->editor, '?month=2099-03')[$item->id];
    expect($before['status'])->toBe('scheduled');

    expect(($this->act)($this->editor, 'move', ['item' => $item->id, 'day' => '2099-03-11'])['accepted'])->toBeTrue()
        ->and(($this->items)($this->editor)[$item->id])->toMatchArray(['status' => 'scheduled', 'day' => '2099-03-11', 'at' => $before['at']]);

    $past = ($this->act)($this->editor, 'move', ['item' => $item->id, 'day' => '2020-01-01']);
    expect($past['accepted'])->toBeFalse()->and($past['reason'])->toContain('passed')
        ->and(($this->items)($this->editor)[$item->id]['day'])->toBe('2099-03-11');
});

it('writes nothing for someone who may not edit the article', function (string $action, array $input): void {
    $item = $this->draft('Not yours', by: $this->editor);

    expect(($this->act)($this->author, $action, ['item' => $item->id, ...$input])['accepted'])->toBeFalse()
        ->and(DB::table('editorial_planner_items')->count())->toBe(0)
        ->and(DB::table('editorial_planner_notes')->count())->toBe(0)
        ->and(($this->items)($this->author))->not->toHaveKey($item->id);
})->with([
    'plan' => ['plan', ['brief' => 'Mine now']],
    'move' => ['move', ['day' => '2099-01-01']],
    'note' => ['note', ['body' => 'Hello']],
    'notes' => ['detail', []],
]);

it('refuses a day, a person or a note that is not one', function (string $action, array $input): void {
    $item = $this->draft('Checked', by: $this->editor);

    expect(($this->act)($this->editor, $action, ['item' => $item->id, ...$input])['accepted'])->toBeFalse()
        ->and(DB::table('editorial_planner_items')->count() + DB::table('editorial_planner_notes')->count())->toBe(0);
})->with([
    'no such day' => ['plan', ['planned' => '2027-02-30']],
    'no such status' => ['plan', ['status' => 'nope']],
    'no such person' => ['plan', ['assignee' => '999999']],
    'an empty note' => ['note', ['body' => '  ']],
    'a long note' => ['note', ['body' => str_repeat('a', 1001)]],
]);

it('tells the person assigned, and lets them discuss an article they cannot open', function (): void {
    $item = $this->draft('Interview', by: $this->editor);
    $sent = fn (): int => DB::table('inbox_items')->where('user_id', $this->author->id)->count();

    expect(($this->act)($this->editor, 'plan', ['item' => $item->id, 'assignee' => (string) $this->author->id, 'brief' => 'Ask about the bridge'])['accepted'])->toBeTrue()
        ->and($sent())->toBe(1)
        ->and(($this->items)($this->author)[$item->id])->toMatchArray(['canEdit' => false, 'brief' => 'Ask about the bridge']);

    $answer = ($this->act)($this->author, 'note', ['item' => $item->id, 'body' => 'Booked for Tuesday']);
    expect($answer['data']['notes'][0])->toMatchArray(['body' => 'Booked for Tuesday', 'mine' => true])
        ->and(DB::table('inbox_items')->where('user_id', $this->editor->id)->count())->toBe(1)
        ->and(($this->act)($this->author, 'plan', ['item' => $item->id, 'brief' => 'Changed'])['accepted'])->toBeFalse();

    $note = $answer['data']['notes'][0]['id'];
    expect(($this->act)($this->editor, 'delete-note', ['item' => $item->id, 'note' => $note])['accepted'])->toBeFalse()
        ->and(($this->act)($this->author, 'delete-note', ['item' => $item->id, 'note' => $note])['data']['notes'])->toBe([]);
});

it('leaves out what a change did not mention', function (): void {
    $item = $this->draft('Kept', by: $this->editor);
    ($this->act)($this->editor, 'plan', ['item' => $item->id, 'assignee' => (string) $this->editor->id, 'brief' => 'Keep me']);
    ($this->act)($this->editor, 'move', ['item' => $item->id, 'day' => '2099-05-01']);

    expect(($this->items)($this->editor)[$item->id])->toMatchArray(['assignee' => (string) $this->editor->id, 'brief' => 'Keep me', 'day' => '2099-05-01']);
});

it('keeps a draft’s status, until it is published or trashed', function (): void {
    $item = $this->draft('Staged', by: $this->editor);
    ($this->act)($this->editor, 'plan', ['item' => $item->id, 'status' => 'pitch']);
    expect(($this->items)($this->editor)[$item->id]['stage'])->toBe('pitch');

    $this->publish($item, by: $this->editor);
    expect(($this->items)($this->editor)[$item->id])->toMatchArray(['status' => 'published', 'stage' => null, 'day' => now()->format('Y-m-d')]);

    $this->trash($item, $this->editor);
    expect(($this->items)($this->editor))->not->toHaveKey($item->id);
});

it('saves a note and a plan from the editor panel', function (): void {
    $item = $this->draft('Panelled', by: $this->editor);
    $admin = User::query()->whereHas('roles', fn ($q) => $q->where('name', 'administrator'))->firstOrFail();

    expect($this->plugin->runJob('add-note', ['itemId' => $item->id, 'values' => ['body' => 'From the panel']])->state)->toBe('finished')
        ->and($this->plugin->runJob('plan-item', ['itemId' => $item->id, 'values' => ['status' => 'assigned', 'assignee' => 'nobody', 'planned' => '2099-06-01', 'brief' => '']])->state)->toBe('finished')
        ->and($this->plugin->runJob('plan-item', ['itemId' => $item->id, 'values' => ['planned' => 'soon']])->state)->toBe('failed');

    $view = $this->plugin->panel('plan')->view($item, $this->editor);
    expect(json_encode($view))->toContain('From the panel')->toContain('2099-06-01')->toContain('Nobody is on this yet')
        ->and(DB::table('editorial_planner_notes')->value('author_id'))->toBe((string) $admin->id);
});

it('exports and erases what it keeps about a person', function (): void {
    $item = $this->draft('Private', by: $this->editor);
    ($this->act)($this->editor, 'note', ['item' => $item->id, 'body' => 'My words']);
    ($this->act)($this->editor, 'plan', ['item' => $item->id, 'assignee' => (string) $this->editor->id]);
    $holder = new NotesHolder;
    $me = new PersonalDataSubject($this->editor->email, (string) $this->editor->id);

    expect($holder->export($me, 1)->groups[0]->values['Note'])->toBe('My words')
        ->and($holder->erase($me, 1)->removed)->toBe(3)
        ->and(DB::table('editorial_planner_notes')->count())->toBe(0)
        ->and(DB::table('editorial_planner_items')->value('assignee_id'))->toBeNull()
        ->and(collect(app(HookDispatcher::class)->collect(new CollectPersonalDataHolders))->map->key()->all())->toContain('editorial-planner.notes');
});

it('keeps a plan when its notice cannot be sent', function (): void {
    $item = $this->draft('Still saved', by: $this->editor);
    // With no kinds of notice on record, sending one throws.
    app()->instance(NoticeRegistry::class, new NoticeRegistry);
    ($this->restart)();

    expect(($this->act)($this->editor, 'plan', ['item' => $item->id, 'assignee' => (string) $this->author->id])['accepted'])->toBeTrue()
        ->and(DB::table('editorial_planner_items')->value('assignee_id'))->toBe((string) $this->author->id)
        ->and(DB::table('inbox_items')->where('user_id', $this->author->id)->count())->toBe(0);
});

it('lets an editor make, rename and reorder statuses, and keeps articles in them', function (): void {
    ($this->manage)($this->editor, 'add', ['label' => '  Legal   check ', 'description' => 'With the lawyer', 'tone' => 'danger'])->assertOk()->assertJson(['accepted' => true]);
    expect(($this->labels)())->toBe(['Pitch', 'Assigned', 'In progress', 'Ready to edit', 'Legal check']);

    $legal = (string) DB::table('editorial_planner_statuses')->where('label', 'Legal check')->value('id');
    $item = $this->draft('Contested', by: $this->editor);
    expect(($this->act)($this->editor, 'plan', ['item' => $item->id, 'status' => $legal])['accepted'])->toBeTrue();

    ($this->manage)($this->editor, 'change', ['status' => $legal, 'label' => 'Lawyers', 'description' => '', 'tone' => 'warn'])->assertJson(['accepted' => true]);
    ($this->manage)($this->editor, 'up', ['status' => $legal])->assertJson(['accepted' => true]);
    ($this->manage)($this->editor, 'up', ['status' => 'pitch'])->assertJson(['accepted' => true]);

    expect(($this->labels)())->toBe(['Pitch', 'Assigned', 'In progress', 'Lawyers', 'Ready to edit'])
        ->and(($this->items)($this->editor)[$item->id])->toMatchArray(['stage' => $legal, 'status' => 'draft']);
});

it('gives a deleted status’s articles the one chosen, or none', function (): void {
    [$one, $two] = [$this->draft('One', by: $this->editor), $this->draft('Two', by: $this->editor)];
    ($this->act)($this->editor, 'plan', ['item' => $one->id, 'status' => 'pitch']);
    ($this->act)($this->editor, 'plan', ['item' => $two->id, 'status' => 'assigned']);

    ($this->manage)($this->editor, 'delete', ['status' => 'pitch', 'to' => 'pitch'])->assertJson(['accepted' => false]);
    ($this->manage)($this->editor, 'delete', ['status' => 'pitch', 'to' => 'gone'])->assertJson(['accepted' => false]);
    expect(($this->labels)())->toHaveCount(4);

    ($this->manage)($this->editor, 'delete', ['status' => 'pitch', 'to' => 'in-progress'])->assertJson(['accepted' => true]);
    ($this->manage)($this->editor, 'delete', ['status' => 'assigned', 'to' => ''])->assertJson(['accepted' => true]);
    $items = ($this->items)($this->editor);

    expect(($this->labels)())->toBe(['In progress', 'Ready to edit'])
        ->and($items[$one->id]['stage'])->toBe('in-progress')
        ->and($items[$two->id]['stage'])->toBeNull();
});

it('changes no status for someone who may not manage them', function (string $action): void {
    ($this->manage)($this->author, $action, ['status' => 'pitch', 'label' => 'Mine', 'tone' => 'info', 'to' => ''])->assertForbidden();
    ($this->as)($this->author)->get('/admin/plugin/editorial-planner/page/statuses')->assertForbidden();

    expect(($this->labels)())->toBe(['Pitch', 'Assigned', 'In progress', 'Ready to edit']);
})->with(['add', 'change', 'up', 'down', 'delete']);

it('refuses a status that is badly named', function (string $label, string $tone): void {
    ($this->manage)($this->editor, 'add', ['label' => $label, 'tone' => $tone])->assertOk()->assertJson(['accepted' => false]);

    expect(($this->labels)())->toHaveCount(4);
})->with(['empty' => ['  ', 'info'], 'too long' => [str_repeat('a', 41), 'info'], 'already there' => ['pITCH', 'info'], 'one of Teme’s' => ['Published', 'info'], 'no such colour' => ['Fine', 'pink']]);

it('changes the status of a draft only', function (): void {
    $item = $this->publish('Out already', by: $this->editor);
    $answer = ($this->act)($this->editor, 'plan', ['item' => $item->id, 'status' => 'pitch']);

    expect($answer['accepted'])->toBeFalse()->and($answer['reason'])->toContain('published')
        ->and(DB::table('editorial_planner_items')->value('stage'))->toBeNull();
});

it('never reschedules a version nobody scheduled', function (): void {
    $item = $this->draft('Approved words', by: $this->editor);
    $this->schedule($item, new DateTimeImmutable('2099-03-04T09:30:00Z'), $this->editor);
    $scheduled = fn (): object => DB::table('contents')->where('id', $item->id)->first(['scheduled_for', 'working_revision_id']);
    $before = $scheduled();
    app(SaveDraft::class)->execute(new SaveDraftInput($item->id, 'Words nobody approved', ['type' => 'doc', 'content' => []], [], (string) $before->working_revision_id, (string) $this->editor->id));

    $answer = ($this->act)($this->editor, 'move', ['item' => $item->id, 'day' => '2099-03-11']);

    expect($answer['accepted'])->toBeFalse()->and($answer['reason'])->toContain('changed since it was scheduled')
        ->and($scheduled()->scheduled_for)->toBe($before->scheduled_for);
});

it('won’t move an article scheduled before it was listening', function (): void {
    $item = $this->draft('Scheduled earlier', by: $this->editor);
    $this->schedule($item, new DateTimeImmutable('2099-03-04T09:30:00Z'), $this->editor);
    DB::table('editorial_planner_items')->delete();

    expect(($this->act)($this->editor, 'move', ['item' => $item->id, 'day' => '2099-03-11'])['accepted'])->toBeFalse()
        ->and(DB::table('contents')->where('id', $item->id)->value('scheduled_for'))->toContain('2099-03-04');
});

it('shows a published article’s plan only to those who may discuss it', function (): void {
    $item = $this->draft('Out now', by: $this->editor);
    $other = $this->person('contributor');
    ($this->act)($this->editor, 'plan', ['item' => $item->id, 'assignee' => (string) $this->author->id, 'planned' => '2099-01-01', 'brief' => 'Source: do not name']);
    ($this->act)($this->editor, 'note', ['item' => $item->id, 'body' => 'Private']);
    $this->publish($item, by: $this->editor);

    expect(($this->items)($other)[$item->id])->toMatchArray(['title' => 'Out now', 'status' => 'published', 'brief' => null, 'assignee' => null, 'planned' => null, 'notes' => 0])
        ->and(($this->act)($other, 'detail', ['item' => $item->id])['accepted'])->toBeFalse()
        ->and(($this->items)($this->author)[$item->id])->toMatchArray(['brief' => 'Source: do not name', 'notes' => 1])
        ->and(($this->act)($this->editor, 'detail', ['item' => $item->id])['data'])->toMatchArray(['brief' => 'Source: do not name', 'total' => 1]);
});

it('keeps a private published article from people who can’t edit it', function (): void {
    $item = $this->publish('Quiet news', by: $this->editor);
    $see = fn (string $to) => app(ChangeVisibility::class)->execute(new ChangeVisibilityInput($item->id, $to, null, (string) $this->editor->id));
    expect(($this->items)($this->author))->toHaveKey($item->id);

    $see('private');
    expect(($this->items)($this->author))->not->toHaveKey($item->id)
        ->and(($this->items)($this->editor))->toHaveKey($item->id);

    $see('public');
    expect(($this->items)($this->author))->toHaveKey($item->id);
});

it('never shows others the title of an unpublished edit', function (): void {
    $rename = fn (string $id, string $title) => app(SaveDraft::class)->execute(new SaveDraftInput($id, $title, ['type' => 'doc', 'content' => []], [], (string) DB::table('contents')->where('id', $id)->value('working_revision_id'), (string) $this->editor->id));
    $item = $this->publish('Minister visits', by: $this->editor);
    $rename($item->id, 'Minister resigns');
    ($this->act)($this->editor, 'plan', ['item' => $item->id, 'brief' => 'Hold until Friday']);
    expect(($this->items)($this->author)[$item->id]['title'])->toBe('Minister visits');

    $this->schedule($item, new DateTimeImmutable('2099-03-04T09:30:00Z'), $this->editor);
    expect(($this->items)($this->author)[$item->id]['title'])->toBe('Minister visits');

    // An earlier version goes live while a later one is still being written.
    $other = $this->draft('First words', by: $this->editor);
    $first = (string) DB::table('contents')->where('id', $other->id)->value('working_revision_id');
    $rename($other->id, 'Later words');
    app(PublishRevision::class)->execute(new PublishRevisionInput($other->id, $first, (string) $this->editor->id));
    expect(($this->items)($this->author)[$other->id]['title'])->toBe('First words');
});

it('says so when a save slips in while the day is moved', function (): void {
    $item = new ItemRef('01hzzzzzzzzzzzzzzzzzzzzzzz', 'post', 'Busy', 'scheduled', null, 'en');
    Store::put($item, ['scheduled_revision_id' => 'one']);
    $content = Mockery::mock(ContentReader::class);
    $content->shouldReceive('draft')->andReturn(new ItemSnapshot($item, 'one', 'busy', [], [], [], [], [], new DateTimeImmutable('2099-03-04T09:30:00Z')));
    $writer = Mockery::mock(ContentWriter::class);
    // As Teme does: it schedules whatever is latest by then, and tells the plugin which.
    $writer->shouldReceive('schedule')->once()->andReturnUsing(function () use ($item): ItemRef {
        Store::put($item, ['scheduled_revision_id' => 'two']);

        return $item;
    });
    $site = Mockery::mock(SiteInfo::class);
    $site->shouldReceive('timeZone')->andReturn('UTC');
    $planner = new Planner($content, $writer, Mockery::mock(PeopleReader::class), Mockery::mock(Notices::class), $site);

    expect(fn () => $planner->move($item->id, '2099-03-11', '1'))->toThrow(Refused::class, 'saved at the same moment');
});
