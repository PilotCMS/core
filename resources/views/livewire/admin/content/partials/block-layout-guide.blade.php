<span aria-hidden="true" class="relative flex h-20 w-full overflow-hidden rounded-md border border-slate-200 bg-slate-50 p-3">
    @if($layout === 'hero')
        <span class="absolute inset-0 bg-gradient-to-br from-slate-200 to-slate-400"></span>
        <span class="relative mt-auto block w-2/3"><span class="mb-2 block h-2 w-3/4 rounded bg-white"></span><span class="mb-1 block h-1 w-full rounded bg-white/70"></span><span class="block h-1 w-2/3 rounded bg-white/70"></span></span>
    @elseif($layout === 'columns')
        <span class="mr-2 h-full w-1/2 rounded border border-dashed border-slate-300 bg-white"></span><span class="h-full w-1/2 rounded border border-dashed border-slate-300 bg-white"></span>
    @elseif($layout === 'media')
        <span class="grid w-full place-items-center rounded bg-slate-200 text-slate-400"><x-jaunt.icon name="image" size="lg" /></span>
    @else
        <span class="m-auto block w-full"><span class="mb-3 block h-2 w-2/3 rounded bg-slate-400"></span><span class="mb-1.5 block h-1 w-full rounded bg-slate-200"></span><span class="mb-1.5 block h-1 w-full rounded bg-slate-200"></span><span class="block h-1 w-3/4 rounded bg-slate-200"></span></span>
    @endif
</span>
