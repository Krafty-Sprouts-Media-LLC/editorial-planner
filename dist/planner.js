// Editorial Planner's screen: a calendar, a board and each person's own list. Plain ES modules, no build
// step: Teme's import map supplies React, Inertia and the kit by name.
import { createElement as h, useEffect, useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import {
    Button, EmptyState, Field, Input, Notice, PageHeader, Segmented, SegmentedItem,
    Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle, StatusPill, Textarea, toast, usePluginPage,
} from '@teme/kit';

const STATUS = {
    draft: ['Draft', 'neutral'],
    review: ['In review', 'warn'],
    scheduled: ['Scheduled', 'info'],
    published: ['Published', 'ok'],
};

// Days are plain YYYY-MM-DD words in the site's time zone, so all sums are done in UTC.
const parse = (day) => new Date(day + 'T00:00:00Z');
const format = (date) => date.toISOString().slice(0, 10);
const addDays = (day, count) => { const d = parse(day); d.setUTCDate(d.getUTCDate() + count); return format(d); };
const addMonths = (month, count) => { const d = parse(month + '-01'); d.setUTCMonth(d.getUTCMonth() + count); return format(d).slice(0, 7); };
const words = (day, options) => new Intl.DateTimeFormat(document.documentElement.lang || undefined, { timeZone: 'UTC', ...options }).format(parse(day));

/** Whole weeks, Monday first, that cover the month. */
function weeksOf(month) {
    const first = month + '-01';
    const start = addDays(first, -((parse(first).getUTCDay() + 6) % 7));
    const next = addMonths(month, 1) + '-01';
    const weeks = [];
    for (let day = start; day < next; day = addDays(day, 7)) weeks.push(Array.from({ length: 7 }, (_, i) => addDays(day, i)));
    return weeks;
}

const movable = (item) => item.canEdit && item.status !== 'published';
const isDraft = (item) => item.canEdit && item.status === 'draft';

function Pill({ item, stages }) {
    const stage = stages.find((s) => s.key === item.stage);
    const [label, tone] = stage ? [stage.label, stage.tone] : STATUS[item.status] || [item.status, 'neutral'];
    return h(StatusPill, { tone }, label);
}

function Card({ item, planner, compact, drag }) {
    const who = planner.names[item.assignee];
    // Not a <button>: Firefox never starts a drag from one.
    return h('div', {
        role: 'button',
        tabIndex: 0,
        onKeyDown: (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); planner.open(item.id); } },
        className: 'ep-card' + (compact ? ' ep-compact' : ''),
        'data-status': item.status,
        'data-item': item.id,
        draggable: compact ? movable(item) : drag && isDraft(item),
        onDragStart: (e) => { e.dataTransfer.setData('text/plain', item.id); e.dataTransfer.effectAllowed = 'move'; },
        onClick: () => planner.open(item.id),
    },
    h('span', { className: 'ep-title' }, item.title || 'Untitled'),
    h('span', { className: 'ep-meta' },
        compact ? h('span', null, item.at || (STATUS[item.status] || [item.status])[0]) : h(Pill, { item, stages: planner.stages }),
        who ? h('span', null, who) : null,
        !compact && item.day ? h('span', null, words(item.day, { day: 'numeric', month: 'short' })) : null,
        item.notes > 0 ? h('span', null, item.notes === 1 ? '1 note' : item.notes + ' notes') : null));
}

function Calendar({ items, planner, month, today }) {
    const [over, setOver] = useState(null);
    const byDay = useMemo(() => {
        const days = {};
        items.forEach((item) => { if (item.day) (days[item.day] ||= []).push(item); });
        Object.values(days).forEach((list) => list.sort((a, b) => (a.at || '').localeCompare(b.at || '')));
        return days;
    }, [items]);
    const weeks = weeksOf(month);
    const go = (to) => router.get(window.location.pathname, { month: to }, { preserveState: true, preserveScroll: true, only: ['data'] });
    const unplanned = items.filter((item) => !item.day && movable(item));

    return h('div', { className: 'ep-stack' },
        h('div', { className: 'ep-bar' },
            h('h2', { className: 'ep-month', 'aria-live': 'polite' }, words(month + '-01', { month: 'long', year: 'numeric' })),
            h('div', { className: 'ep-actions' },
                h(Button, { variant: 'neutral', onClick: () => go(addMonths(month, -1)) }, 'Previous'),
                h(Button, { variant: 'neutral', onClick: () => go(today.slice(0, 7)) }, 'Today'),
                h(Button, { variant: 'neutral', onClick: () => go(addMonths(month, 1)) }, 'Next'))),
        h('div', { className: 'ep-calendar' },
            weeks[0].map((day) => h('div', { key: day, className: 'ep-weekday' }, words(day, { weekday: 'short' }))),
            weeks.flat().map((day) => h('section', {
                key: day,
                className: 'ep-day' + (day.startsWith(month) ? '' : ' ep-outside') + (day === today ? ' ep-today' : '') + (over === day ? ' ep-over' : '') + (byDay[day] ? '' : ' ep-empty'),
                'data-day': day,
                'aria-label': words(day, { weekday: 'long', day: 'numeric', month: 'long' }),
                onDragOver: (e) => { e.preventDefault(); setOver(day); },
                onDragLeave: (e) => { if (!e.currentTarget.contains(e.relatedTarget)) setOver(null); },
                onDrop: (e) => { e.preventDefault(); setOver(null); planner.move(e.dataTransfer.getData('text/plain'), day); },
            },
            h('span', { className: 'ep-date' }, h('span', { className: 'ep-long' }, words(day, { weekday: 'short' }) + ' '), Number(day.slice(8))),
            (byDay[day] || []).map((item) => h(Card, { key: item.id, item, planner, compact: true }))))),
        unplanned.length === 0 ? null : h('section', { className: 'ep-stack' },
            h('h2', { className: 'ep-heading' }, 'No day yet (' + unplanned.length + ')'),
            h('p', { className: 'ep-quiet' }, 'Drag one onto a day, or open it and choose one. It won’t publish until someone schedules or publishes it.'),
            h('div', { className: 'ep-unplanned' }, unplanned.slice(0, 40).map((item) => h(Card, { key: item.id, item, planner, compact: true })))));
}

function Board({ items, planner }) {
    const [over, setOver] = useState(null);
    // `to` is the status a dropped draft takes; a column of Teme's own takes no drops, and says why.
    const columns = [
        { key: 'teme-draft', label: 'Draft', to: '', has: (i) => i.status === 'draft' && !planner.stages.some((s) => s.key === i.stage) },
        ...planner.stages.map((s) => ({ key: s.key, label: s.label, hint: s.description, to: s.key, has: (i) => i.status === 'draft' && i.stage === s.key })),
        { key: 'teme-review', label: 'In review', why: 'Open the article to send it for review.', has: (i) => i.status === 'review' },
        { key: 'teme-scheduled', label: 'Scheduled', why: 'Open the article to schedule it.', has: (i) => i.status === 'scheduled' },
    ];
    return h('div', { className: 'ep-stack' },
        h('p', { className: 'ep-quiet' }, 'Drag a draft to another status, or open it and choose one. ',
            h('a', { className: 'ep-link', href: '/admin/plugin/editorial-planner/page/statuses' }, 'Manage statuses'), ' (editors only)'),
        h('div', { className: 'ep-board' }, columns.map((column) => {
            const own = items.filter(column.has);
            return h('section', {
                key: column.key,
                className: 'ep-column' + (over === column.key ? ' ep-over' : ''),
                'data-column': column.key,
                'aria-label': column.label,
                onDragOver: (e) => { e.preventDefault(); setOver(column.key); },
                onDragLeave: (e) => { if (!e.currentTarget.contains(e.relatedTarget)) setOver(null); },
                onDrop: (e) => {
                    e.preventDefault();
                    setOver(null);
                    if (column.why) toast.error(column.why);
                    else planner.status(e.dataTransfer.getData('text/plain'), column.to, column.label);
                },
            },
            h('h2', { className: 'ep-heading', title: column.hint || undefined }, column.label, ' ', h('span', { className: 'ep-quiet' }, own.length)),
            own.slice(0, 50).map((item) => h(Card, { key: item.id, item, planner, drag: true })),
            own.length > 50 ? h('p', { className: 'ep-quiet' }, 'and ' + (own.length - 50) + ' more') : null);
        })));
}

function Mine({ items, planner, me }) {
    const own = items.filter((i) => i.assignee === me && i.status !== 'published')
        .sort((a, b) => (a.day || '9999').localeCompare(b.day || '9999'));
    if (own.length === 0) return h(EmptyState, { kind: 'nothing-yet', title: 'Nothing is assigned to you', description: 'Articles someone puts you on show here, the soonest first.' });
    return h('div', { className: 'ep-list' }, own.map((item) => h(Card, { key: item.id, item, planner })));
}

function Detail({ item, planner, me, act, saved, close }) {
    const [plan, setPlan] = useState({ ...(isDraft(item) ? { status: planner.stages.some((s) => s.key === item.stage) ? item.stage : '' } : {}), assignee: item.assignee || '', planned: item.planned || '', brief: item.brief || '' });
    const [talk, setTalk] = useState(null);
    const [body, setBody] = useState('');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        let gone = false;
        act('detail', { item: item.id }).then((answer) => {
            if (!gone) setTalk(answer.accepted ? answer.data : { notes: [], total: 0, refused: answer.reason });
        });
        return () => { gone = true; };
    }, [item.id]);

    const run = async (action, input, done) => {
        setBusy(true);
        const answer = await act(action, { item: item.id, ...input });
        setBusy(false);
        if (!answer.accepted) return void toast.error(answer.reason);
        done(answer);
    };
    const set = (key) => (e) => setPlan({ ...plan, [key]: e.target.value });

    return h('div', { className: 'ep-detail' },
        h('div', { className: 'ep-meta' }, h(Pill, { item, stages: planner.stages }),
            item.canEdit
                ? h(Button, { variant: 'neutral', asChild: true }, h('a', { href: '/admin/content/' + item.id + '/edit' }, 'Open the article'))
                : h('span', { className: 'ep-quiet' }, item.status === 'published' ? 'Published' : 'Someone else’s draft: you can read the plan, not the article.')),
        item.status === 'scheduled' ? h('p', { className: 'ep-quiet' }, 'Goes live ' + words(item.day, { weekday: 'long', day: 'numeric', month: 'long' }) + ' at ' + item.at + '. Drag it on the calendar, or change it in the article.') : null,
        item.canEdit
            ? h('form', { className: 'ep-stack', onSubmit: (e) => { e.preventDefault(); run('plan', plan, () => { toast.success('Plan saved'); saved(); }); } },
                isDraft(item) ? h(Field, { htmlFor: 'ep-status', label: 'Status' },
                    h('select', { id: 'ep-status', className: 'ep-select', value: plan.status, onChange: set('status') },
                        h('option', { value: '' }, 'Draft'),
                        planner.stages.map((s) => h('option', { key: s.key, value: s.key }, s.label)))) : null,
                h(Field, { htmlFor: 'ep-assignee', label: 'Assigned to' },
                    h('select', { id: 'ep-assignee', className: 'ep-select', value: plan.assignee, onChange: set('assignee') },
                        h('option', { value: '' }, 'Nobody'),
                        planner.people.map((p) => h('option', { key: p.id, value: p.id }, p.name)))),
                h(Field, { htmlFor: 'ep-planned', label: 'Planned for', help: 'A plan only. It doesn’t schedule the article.' },
                    h(Input, { id: 'ep-planned', type: 'date', value: plan.planned, onChange: set('planned') })),
                h(Field, { htmlFor: 'ep-brief', label: 'Brief' },
                    h(Textarea, { id: 'ep-brief', rows: 4, maxLength: 2000, value: plan.brief, onChange: set('brief') })),
                h('div', null, h(Button, { type: 'submit', disabled: busy }, 'Save plan')))
            : item.brief || talk?.brief ? h('p', { className: 'ep-body' }, item.brief || talk.brief) : null,
        talk?.refused ? null : h('section', { className: 'ep-stack' },
            h('h3', { className: 'ep-heading' }, 'Private notes'),
            h('form', { className: 'ep-stack', onSubmit: (e) => { e.preventDefault(); run('note', { body }, (a) => { setBody(''); setTalk(a.data); saved(); }); } },
                h(Field, { htmlFor: 'ep-note', label: 'New note', help: 'Only the team sees notes. Readers never do.' },
                    h(Textarea, { id: 'ep-note', rows: 3, maxLength: 1000, value: body, onChange: (e) => setBody(e.target.value) })),
                h('div', null, h(Button, { type: 'submit', variant: 'neutral', disabled: busy || body.trim() === '' }, 'Add note'))),
            talk === null ? h('p', { className: 'ep-quiet' }, 'Loading notes…') : talk.notes.map((note) => h('article', { key: note.id, className: 'ep-note' },
                h('p', { className: 'ep-meta' }, h('strong', null, note.by),
                    h('time', { dateTime: note.at }, new Date(note.at).toLocaleString(document.documentElement.lang || undefined, { dateStyle: 'medium', timeStyle: 'short' })),
                    note.mine ? h('button', { type: 'button', className: 'ep-link', disabled: busy, onClick: () => run('delete-note', { note: note.id }, (a) => { setTalk(a.data); saved(); }) }, 'Delete') : null),
                h('p', { className: 'ep-body' }, note.body))),
            talk && talk.total > talk.notes.length ? h('p', { className: 'ep-quiet' }, (talk.total - talk.notes.length) + ' older notes aren’t shown.') : null));
}

export default function EditorialPlanner() {
    const { props, act, reload } = usePluginPage();
    const [view, setView] = useState('calendar');
    const [person, setPerson] = useState('');
    const [openId, setOpenId] = useState(null);
    // What a drop changed, until the server's answer comes back.
    const [moved, setMoved] = useState({});

    useEffect(() => setMoved({}), [props.items]);

    if (!props.items) return null;

    const all = props.items.map((item) => (moved[item.id] ? { ...item, ...moved[item.id] } : item));
    const items = person === '' ? all : all.filter((i) => (person === 'nobody' ? !i.assignee : i.assignee === person));
    const open = all.find((i) => i.id === openId);
    const undo = (id) => setMoved((m) => { const rest = { ...m }; delete rest[id]; return rest; });
    const planner = {
        people: props.people,
        stages: props.stages,
        names: Object.fromEntries(props.people.map((p) => [p.id, p.name])),
        open: setOpenId,
        move: async (id, day) => {
            const item = all.find((i) => i.id === id);
            if (!item || !movable(item) || item.day === day) return;
            setMoved((m) => ({ ...m, [id]: { day } }));
            const answer = await act('move', { item: id, day });
            if (!answer.accepted) { undo(id); toast.error(answer.reason); reload(); return; }
            toast.success((item.status === 'scheduled' ? 'Rescheduled for ' : 'Planned for ') + words(day, { day: 'numeric', month: 'long' }));
            reload();
        },
        status: async (id, to, label) => {
            const item = all.find((i) => i.id === id);
            if (!item || (item.stage || '') === to && item.status === 'draft') return;
            if (!isDraft(item)) { toast.error('Only a draft can take that status.'); return; }
            setMoved((m) => ({ ...m, [id]: { stage: to || null } }));
            const answer = await act('plan', { item: id, status: to });
            if (!answer.accepted) { undo(id); toast.error(answer.reason); return; }
            toast.success('Moved to ' + label);
            reload();
        },
    };

    return h('div', { className: 'ep ep-stack' },
        h(PageHeader, { title: 'Editorial Planner', description: 'What the team is working on, who is on it, and when it’s due. Days are in ' + props.timeZone + ' time.' }),
        props.incomplete ? h(Notice, { tone: 'info' }, 'This site has more unpublished articles than Editorial Planner shows at once, so some are left out.') : null,
        h('div', { className: 'ep-bar' },
            h(Segmented, { type: 'single', value: view, 'aria-label': 'View', onValueChange: (v) => v && setView(v) },
                h(SegmentedItem, { value: 'calendar' }, 'Calendar'), h(SegmentedItem, { value: 'board' }, 'Board'), h(SegmentedItem, { value: 'mine' }, 'My work')),
            view === 'mine' ? null : h('select', { className: 'ep-select ep-filter', 'aria-label': 'Assigned to', value: person, onChange: (e) => setPerson(e.target.value) },
                h('option', { value: '' }, 'Everyone'), h('option', { value: 'nobody' }, 'Nobody yet'),
                props.people.map((p) => h('option', { key: p.id, value: p.id }, p.name)))),
        view === 'calendar' ? h(Calendar, { items, planner, month: props.month, today: props.today })
            : view === 'board' ? h(Board, { items, planner })
                : h(Mine, { items: all, planner, me: props.me }),
        h(Sheet, { open: open !== undefined, onOpenChange: (is) => { if (!is) setOpenId(null); } },
            open ? h(SheetContent, null,
                h(SheetHeader, null, h(SheetTitle, null, open.title || 'Untitled'), h(SheetDescription, null, 'Plan and private notes')),
                h(Detail, { key: open.id, item: open, planner, me: props.me, act, saved: reload })) : null));
}
