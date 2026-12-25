// The Planner statuses screen: make, change, order and delete the statuses a draft can have.
import { createElement as h, useState } from 'react';
import { Button, EmptyState, Field, Input, PageHeader, StatusPill, toast, usePluginPage } from '@teme/kit';

const COLOURS = [['neutral', 'Grey'], ['info', 'Blue'], ['ok', 'Green'], ['warn', 'Yellow'], ['danger', 'Red']];
const articles = (count) => (count === 1 ? '1 article' : count + ' articles');

function Form({ status, busy, save, cancel }) {
    const [values, setValues] = useState({ label: status?.label || '', description: status?.description || '', tone: status?.tone || 'info' });
    const id = (key) => 'ep-' + (status?.key || 'new') + '-' + key;
    const set = (key) => (e) => setValues({ ...values, [key]: e.target.value });

    return h('form', { className: 'ep-form', 'aria-label': status ? 'Change ' + status.label : 'New status', onSubmit: (e) => { e.preventDefault(); save(values); } },
        h(Field, { htmlFor: id('label'), label: 'Name', required: true }, h(Input, { id: id('label'), maxLength: 40, required: true, autoFocus: true, value: values.label, onChange: set('label') })),
        h(Field, { htmlFor: id('description'), label: 'Description', help: 'Shown when someone points at the column on the board.' }, h(Input, { id: id('description'), maxLength: 200, value: values.description, onChange: set('description') })),
        h(Field, { htmlFor: id('tone'), label: 'Colour' }, h('select', { id: id('tone'), className: 'ep-select', value: values.tone, onChange: set('tone') }, COLOURS.map(([tone, name]) => h('option', { key: tone, value: tone }, name)))),
        h('div', { className: 'ep-actions' }, h(Button, { type: 'submit', disabled: busy }, status ? 'Save' : 'Add status'), h(Button, { type: 'button', variant: 'neutral', onClick: cancel }, 'Cancel')));
}

function Delete({ status, others, count, busy, remove, cancel }) {
    const [to, setTo] = useState('');
    const id = 'ep-' + status.key + '-to';
    return h('form', { className: 'ep-form', 'aria-label': 'Delete ' + status.label, onSubmit: (e) => { e.preventDefault(); remove(to); } },
        h('p', null, 'Delete “' + status.label + '”? This can’t be undone. Its articles aren’t deleted.'),
        count > 0 ? h(Field, { htmlFor: id, label: 'Move its ' + articles(count) + ' to' },
            h('select', { id, className: 'ep-select', value: to, onChange: (e) => setTo(e.target.value) },
                h('option', { value: '' }, 'Draft (no status)'), others.map((s) => h('option', { key: s.key, value: s.key }, s.label)))) : null,
        h('div', { className: 'ep-actions' }, h(Button, { type: 'submit', variant: 'destructive', disabled: busy }, 'Delete status'), h(Button, { type: 'button', variant: 'neutral', onClick: cancel }, 'Cancel')));
}

export default function Statuses() {
    const { props, act, reload } = usePluginPage();
    // What is open: null, 'new', or a status's key with what is being done to it.
    const [open, setOpen] = useState(null);
    const [busy, setBusy] = useState(false);
    const statuses = props.statuses || [];
    const close = () => setOpen(null);

    const run = async (action, input, done) => {
        setBusy(true);
        const answer = await act(action, input);
        setBusy(false);
        if (!answer.accepted) { toast.error(answer.reason); return; }
        close();
        if (done) toast.success(done);
        reload();
    };

    return h('div', { className: 'ep ep-stack' },
        h(PageHeader, { title: 'Planner statuses', description: 'The steps a draft goes through on your site. Teme still treats each of them as a draft, so none can publish anything.' }),
        h('div', { className: 'ep-actions' },
            h(Button, { disabled: statuses.length >= props.most, onClick: () => setOpen('new') }, 'New status'),
            h(Button, { variant: 'neutral', asChild: true }, h('a', { href: '/admin/plugin/editorial-planner/page/planner' }, 'Open the planner')),
            statuses.length >= props.most ? h('span', { className: 'ep-quiet' }, 'A site can have at most ' + props.most + '.') : null),
        open === 'new' ? h(Form, { busy, cancel: close, save: (values) => run('add', values, 'Status added') }) : null,
        statuses.length === 0 ? h(EmptyState, { kind: 'nothing-yet', title: 'No statuses', description: 'Add the steps your drafts go through, such as Pitch or Ready to edit.' }) : null,
        statuses.map((status, at) => {
            const count = props.counts[status.key] || 0;
            if (open?.key === status.key && open.doing === 'change') return h(Form, { key: status.key, status, busy, cancel: close, save: (values) => run('change', { status: status.key, ...values }, 'Status saved') });
            if (open?.key === status.key) return h(Delete, { key: status.key, status, count, busy, others: statuses.filter((s) => s.key !== status.key), cancel: close, remove: (to) => run('delete', { status: status.key, to }, 'Status deleted') });
            const button = (label, props) => h(Button, { variant: 'neutral', size: 'sm', 'aria-label': label + ' ' + status.label, ...props }, label);
            return h('div', { key: status.key, className: 'ep-status', 'data-status-row': status.label },
                h('div', null, h(StatusPill, { tone: status.tone }, status.label), h('span', { className: 'ep-quiet' }, [status.description, articles(count)].filter(Boolean).join(' · '))),
                h('div', { className: 'ep-actions' },
                    button('Move up', { disabled: busy || at === 0, onClick: () => run('up', { status: status.key }) }),
                    button('Move down', { disabled: busy || at === statuses.length - 1, onClick: () => run('down', { status: status.key }) }),
                    button('Change', { onClick: () => setOpen({ key: status.key, doing: 'change' }) }),
                    button('Delete', { onClick: () => setOpen({ key: status.key, doing: 'delete' }) })));
        }));
}
