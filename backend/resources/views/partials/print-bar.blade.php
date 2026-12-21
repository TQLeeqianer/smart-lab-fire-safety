{{-- A slim bar along the top of a printable page: back on the left, print on the right. Hidden on paper. --}}
<style>
    .print-bar { position: sticky; top: 0; z-index: 50; display: flex; align-items: center; gap: 12px; margin: -24px -16px 20px; padding: 10px 20px; border-bottom: 1px solid rgb(0 0 0 / 8%); background: rgb(255 255 255 / 88%); backdrop-filter: blur(12px); }
    .print-bar__back { display: inline-flex; align-items: center; gap: 6px; min-height: 38px; padding: 0 12px; border: 0; border-radius: 10px; color: #333; background: transparent; font: inherit; font-weight: 600; text-decoration: none; cursor: pointer; }
    .print-bar__back:hover { background: rgb(0 0 0 / 6%); }
    .print-bar__title { flex: 1; overflow: hidden; color: #111; font-weight: 700; text-overflow: ellipsis; white-space: nowrap; }
    .print-bar__print { display: inline-flex; align-items: center; gap: 8px; min-height: 38px; padding: 0 16px; border: 0; border-radius: 999px; color: #fff; background: #111; font: inherit; font-weight: 600; cursor: pointer; }
    .print-bar__print:hover { background: #333; }
    .print-bar svg { width: 18px; height: 18px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
    @media print { .print-bar { display: none; } }
</style>
<nav class="print-bar" aria-label="Page actions">
    <a class="print-bar__back" href="{{ url()->previous() !== url()->current() ? url()->previous() : route('admin.roll-call') }}"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>Back</a>
    <span class="print-bar__title">{{ $title }}</span>
    <button type="button" class="print-bar__print" onclick="window.print()"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><path d="M6 14h12v8H6z"/></svg>{{ $label ?? 'Print' }}</button>
</nav>
