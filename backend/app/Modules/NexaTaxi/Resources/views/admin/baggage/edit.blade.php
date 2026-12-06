@extends('admin.layouts.app')

@section('title', __('Bagage'))

@section('content')
<div class="kt-container-fixed min-w-0">
    <div class="flex flex-wrap items-center justify-between gap-3 pb-7.5">
        <div class="min-w-0">
            <h1 class="text-xl font-medium leading-none text-mono">{{ __('Bagage') }}</h1>
            <p class="text-sm text-muted-foreground mt-2 mb-0 leading-relaxed max-w-3xl">
                {{ __('Sleep een soort in een blok en zet het aantal. Een blok is een combinatie die nog in een normale taxi past. Meer, of een andere mix, maakt het voertuig een busje. Dit geldt voor alle tenants, de website en de app.') }}
            </p>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.taxi.baggage.update') }}" id="baggage-fit-form" class="grid gap-5 lg:gap-7.5">
        @csrf
        @method('PUT')
        <input type="hidden" name="blocks" id="baggage-blocks-input" value="">

        <div class="baggage-layout">
            <div class="kt-card w-full min-w-0 baggage-types">
                <div class="kt-card-header px-4 py-4">
                    <h3 class="kt-card-title mb-0">{{ __('Bagagesoorten') }}</h3>
                </div>
                <div class="kt-card-content p-4" id="baggage-catalog" data-baggage-remove>
                    <p class="text-xs text-muted-foreground mb-3">{{ __('Sleep een soort uit een blok hierheen om hem te verwijderen.') }}</p>
                    <div class="baggage-type-list" id="baggage-type-list"></div>
                </div>
            </div>

            <div class="baggage-main min-w-0">
                <div class="baggage-main-bar">
                    <h2 class="text-sm font-medium text-mono mb-0">{{ __('Combinaties') }}</h2>
                    <button type="button" class="kt-btn kt-btn-outline shrink-0" id="baggage-add-block">{{ __('Blok toevoegen') }}</button>
                </div>
                <div class="baggage-board" id="baggage-blocks"></div>
            </div>
        </div>

        <div class="admin-form-actions flex flex-wrap items-center justify-end gap-2.5 w-full min-w-0">
            <button type="submit" class="kt-btn kt-btn-primary">{{ __('Opslaan') }}</button>
        </div>
    </form>
</div>

<style>
    .baggage-layout {
        display: grid;
        gap: 16px;
        align-items: start;
    }
    .baggage-type-list,
    .baggage-block {
        display: grid;
        gap: 8px;
    }
    .baggage-main {
        display: grid;
        gap: 12px;
    }
    .baggage-main-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }
    .baggage-board {
        display: grid;
        gap: 12px;
        grid-template-columns: minmax(0, 1fr);
    }
    .baggage-card-header {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 12px 14px;
    }
    .baggage-card-header .kt-card-title {
        min-width: 0;
        overflow-wrap: anywhere;
    }
    .baggage-chip {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 8px 10px;
        border: 1px solid var(--border);
        border-radius: 10px;
        background: transparent;
        cursor: grab;
    }
    .baggage-chip-label {
        min-width: 0;
        flex: 1;
        white-space: normal;
        overflow-wrap: anywhere;
        line-height: 1.3;
    }
    .baggage-block {
        border: 1px dashed var(--border);
        border-radius: 12px;
        min-height: 72px;
        padding: 10px;
    }
    .baggage-block.is-over,
    #baggage-catalog.is-over {
        outline: 2px solid #f97316;
        outline-offset: 2px;
    }
    .baggage-qty {
        width: 3.5rem;
        flex: 0 0 auto;
        padding-inline: 6px;
    }
    @media (max-width: 959px) {
        .baggage-type-list {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (min-width: 720px) {
        .baggage-board {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }
    @media (min-width: 960px) {
        .baggage-layout {
            grid-template-columns: 220px minmax(0, 1fr);
        }
        .baggage-types {
            position: sticky;
            top: 12px;
        }
    }
    @media (min-width: 1200px) {
        .baggage-board {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }
</style>

<script>
(function () {
    var types = @json($types);
    var blocks = @json($blocks);
    var labels = {};
    types.forEach(function (type) { labels[type.key] = type.title; });

    var catalog = document.getElementById('baggage-catalog');
    var typeList = document.getElementById('baggage-type-list');
    var board = document.getElementById('baggage-blocks');
    var addBtn = document.getElementById('baggage-add-block');
    var form = document.getElementById('baggage-fit-form');
    var input = document.getElementById('baggage-blocks-input');
    var drag = null;

    function uid() {
        return 'fit-' + Math.random().toString(36).slice(2, 10);
    }

    function renderTypes() {
        typeList.innerHTML = '';
        types.forEach(function (type) {
            var chip = document.createElement('div');
            chip.className = 'baggage-chip';
            chip.draggable = true;
            chip.textContent = type.title;
            chip.addEventListener('dragstart', function (event) {
                drag = { kind: 'catalog', key: type.key, handled: false };
                event.dataTransfer.effectAllowed = 'copy';
                event.dataTransfer.setData('text/plain', type.key);
            });
            typeList.appendChild(chip);
        });
    }

    function render() {
        board.innerHTML = '';
        blocks.forEach(function (block, index) {
            var card = document.createElement('div');
            card.className = 'kt-card w-full min-w-0';

            var header = document.createElement('div');
            header.className = 'kt-card-header baggage-card-header';
            var title = document.createElement('h3');
            title.className = 'kt-card-title mb-0';
            title.textContent = @json(__('Combinatie')) + ' ' + (index + 1);
            var remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'kt-btn kt-btn-icon kt-btn-sm kt-btn-ghost text-destructive';
            remove.title = @json(__('Blok verwijderen'));
            remove.setAttribute('aria-label', @json(__('Blok verwijderen')));
            remove.innerHTML = '<i class="ki-filled ki-trash" aria-hidden="true"></i>';
            remove.addEventListener('click', function () {
                blocks = blocks.filter(function (row) { return row.id !== block.id; });
                render();
            });
            header.appendChild(title);
            header.appendChild(remove);

            var body = document.createElement('div');
            body.className = 'kt-card-content p-3';
            var zone = document.createElement('div');
            zone.className = 'baggage-block grid gap-2';
            zone.addEventListener('dragover', function (event) {
                event.preventDefault();
                zone.classList.add('is-over');
            });
            zone.addEventListener('dragleave', function () {
                zone.classList.remove('is-over');
            });
            zone.addEventListener('drop', function (event) {
                event.preventDefault();
                zone.classList.remove('is-over');
                if (!drag) return;
                drag.handled = true;
                if (drag.kind === 'catalog') {
                    addItem(block.id, drag.key);
                } else if (drag.kind === 'item' && drag.blockId !== block.id) {
                    moveItem(drag.blockId, block.id, drag.key);
                }
            });

            if (!block.items.length) {
                var empty = document.createElement('p');
                empty.className = 'text-sm text-muted-foreground mb-0';
                empty.textContent = @json(__('Sleep een soort hierheen'));
                zone.appendChild(empty);
            }

            block.items.forEach(function (item) {
                var row = document.createElement('div');
                row.className = 'baggage-chip';
                row.draggable = true;
                row.addEventListener('dragstart', function (event) {
                    drag = { kind: 'item', blockId: block.id, key: item.key, handled: false };
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', item.key);
                });
                row.addEventListener('dragend', function () {
                    if (drag && drag.kind === 'item' && drag.blockId === block.id && drag.key === item.key && !drag.handled) {
                        removeItem(block.id, item.key);
                    }
                    drag = null;
                });

                var name = document.createElement('span');
                name.className = 'baggage-chip-label text-sm';
                name.textContent = labels[item.key] || item.key;
                var qty = document.createElement('input');
                qty.type = 'number';
                qty.min = '1';
                qty.max = '20';
                qty.value = String(item.qty);
                qty.className = 'kt-input baggage-qty';
                qty.setAttribute('aria-label', (labels[item.key] || item.key) + ' ' + @json(__('aantal')));
                qty.addEventListener('click', function (event) { event.stopPropagation(); });
                qty.addEventListener('change', function () {
                    var next = Math.max(1, Math.min(20, parseInt(qty.value, 10) || 1));
                    item.qty = next;
                    qty.value = String(next);
                });
                row.appendChild(name);
                row.appendChild(qty);
                zone.appendChild(row);
            });

            body.appendChild(zone);
            card.appendChild(header);
            card.appendChild(body);
            board.appendChild(card);
        });
    }

    function findBlock(id) {
        return blocks.filter(function (block) { return block.id === id; })[0];
    }

    function addItem(blockId, key) {
        var block = findBlock(blockId);
        if (!block) return;
        var existing = block.items.filter(function (item) { return item.key === key; })[0];
        if (existing) {
            existing.qty = Math.min(20, existing.qty + 1);
        } else {
            block.items.push({ key: key, qty: 1 });
        }
        render();
    }

    function removeItem(blockId, key) {
        var block = findBlock(blockId);
        if (!block) return;
        block.items = block.items.filter(function (item) { return item.key !== key; });
        render();
    }

    function moveItem(fromId, toId, key) {
        var from = findBlock(fromId);
        if (!from) return;
        var moving = from.items.filter(function (item) { return item.key === key; })[0];
        if (!moving) return;
        from.items = from.items.filter(function (item) { return item.key !== key; });
        var to = findBlock(toId);
        if (!to) return;
        var existing = to.items.filter(function (item) { return item.key === key; })[0];
        if (existing) {
            existing.qty = Math.min(20, existing.qty + moving.qty);
        } else {
            to.items.push({ key: key, qty: moving.qty });
        }
        render();
    }

    catalog.addEventListener('dragover', function (event) {
        if (drag && drag.kind === 'item') {
            event.preventDefault();
            catalog.classList.add('is-over');
        }
    });
    catalog.addEventListener('dragleave', function () {
        catalog.classList.remove('is-over');
    });
    catalog.addEventListener('drop', function (event) {
        event.preventDefault();
        catalog.classList.remove('is-over');
        if (drag && drag.kind === 'item') {
            drag.handled = true;
            removeItem(drag.blockId, drag.key);
        }
    });

    addBtn.addEventListener('click', function () {
        blocks.push({ id: uid(), items: [] });
        render();
    });

    form.addEventListener('submit', function () {
        input.value = JSON.stringify(blocks);
    });

    renderTypes();
    render();
})();
</script>
@endsection
