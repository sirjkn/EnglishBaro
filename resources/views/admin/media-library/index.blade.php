<x-layouts.admin title="Media Library">
    <div class="mb-6 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-bold text-gray-900 dark:text-white">Media Library</h1>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">Upload videos, audio, images and documents here, then pick them with "Use existing" when editing a lesson or question.</p>
        </div>
    </div>

    <div x-data="lessonMediaUploader()" class="rounded-lg border-2 border-indigo-300 bg-white dark:border-indigo-700 dark:bg-gray-800">
        <x-lesson-media-fields />
    </div>

    <div x-data="{
            selected: [],
            get allSelected() { return this.selected.length > 0 && this.selected.length === {{ $media->where('resources_count', 0)->count() }}; },
            toggleAll(checked) {
                this.selected = checked ? [{{ $media->where('resources_count', 0)->pluck('id')->implode(',') }}] : [];
            },
            bulkDelete() {
                if (! this.selected.length || ! confirm('Delete ' + this.selected.length + ' file' + (this.selected.length === 1 ? '' : 's') + '?')) return;

                fetch('{{ route('admin.media-uploads.bulk-destroy') }}', {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ ids: this.selected }),
                })
                    .then((r) => r.json())
                    .then((data) => {
                        (data.deleted || []).forEach((id) => {
                            document.querySelector('tr[data-media-id=\'' + id + '\']')?.remove();
                        });
                        if ((data.skipped || []).length) {
                            alert('Some files are attached to a lesson and were not deleted.');
                        }
                        this.selected = [];
                    })
                    .catch(() => alert('Could not delete the selected files.'));
            },
        }"
        class="mt-8">
        <div class="mb-2 flex h-8 items-center justify-between" x-show="selected.length">
            <p class="text-sm text-gray-600 dark:text-gray-300"><span x-text="selected.length"></span> selected</p>
            <button type="button" @click="bulkDelete()" class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-red-700">Delete selected</button>
        </div>

        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800">
            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-900">
                    <tr>
                        <th class="w-10 px-4 py-2.5">
                            <input type="checkbox" :checked="allSelected" @change="toggleAll($event.target.checked)" class="rounded border-gray-300 text-indigo-600">
                        </th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">File</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Type</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Stored on</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Uploaded</th>
                        <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">In use</th>
                        <th class="px-4 py-2.5"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @forelse ($media as $item)
                        <tr data-media-id="{{ $item->id }}">
                            <td class="px-4 py-2.5">
                                @if ($item->resources_count === 0)
                                    <input type="checkbox" value="{{ $item->id }}" x-model.number="selected" class="rounded border-gray-300 text-indigo-600">
                                @endif
                            </td>
                            <td class="flex items-center gap-2 px-4 py-2.5 text-sm text-gray-700 dark:text-gray-200">
                                @if ($item->type === 'image' && $item->resolved_url)
                                    <img src="{{ $item->resolved_url }}" alt="" class="h-8 w-8 flex-none rounded object-cover ring-1 ring-black/10 dark:ring-white/10">
                                @elseif ($item->type === 'video')
                                    <x-icons.play-circle class="h-4 w-4 flex-none text-indigo-500" />
                                @elseif ($item->type === 'audio')
                                    <x-icons.music-note class="h-4 w-4 flex-none text-indigo-500" />
                                @else
                                    <x-icons.book-open class="h-4 w-4 flex-none text-indigo-500" />
                                @endif
                                <span class="truncate">{{ $item->title ?: ($item->original_filename ?: 'Untitled') }}</span>
                            </td>
                            <td class="px-4 py-2.5 text-sm capitalize text-gray-500 dark:text-gray-400">{{ $item->type }}</td>
                            <td class="px-4 py-2.5 text-sm text-gray-500 dark:text-gray-400">{{ $item->isMux() ? 'Mux' : ($item->isExternal() ? 'External link' : 'This server') }}</td>
                            <td class="px-4 py-2.5 text-sm text-gray-500 dark:text-gray-400">{{ $item->created_at->format('d M Y') }}</td>
                            <td class="px-4 py-2.5 text-sm text-gray-500 dark:text-gray-400">
                                @if ($item->resources_count > 0)
                                    <span class="rounded-full bg-green-50 px-2 py-0.5 text-xs font-medium text-green-700 dark:bg-green-900/30 dark:text-green-300">{{ $item->resources_count }} lesson{{ $item->resources_count === 1 ? '' : 's' }}</span>
                                @else
                                    <span class="text-xs text-gray-400">Not attached</span>
                                @endif
                            </td>
                            <td class="px-4 py-2.5 text-right">
                                @if ($item->resources_count === 0)
                                    <button type="button"
                                            @click="if (confirm('Delete this file?')) {
                                                fetch('{{ route('admin.media-uploads.destroy', $item) }}', {
                                                    method: 'DELETE',
                                                    headers: {
                                                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                                                        'X-Requested-With': 'XMLHttpRequest',
                                                    },
                                                }).then((r) => { if (r.ok) $el.closest('tr').remove(); else alert('Could not delete that file.'); });
                                            }"
                                            class="text-xs font-medium text-red-600 hover:text-red-500">Delete</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-sm text-gray-400">No files uploaded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $media->links() }}
        </div>
    </div>
</x-layouts.admin>
