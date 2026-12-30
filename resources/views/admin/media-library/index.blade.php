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

    <div class="mt-8 overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800">
        <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
            <thead class="bg-gray-50 dark:bg-gray-900">
                <tr>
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
                    <tr>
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
                                        x-data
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
                        <td colspan="6" class="px-4 py-6 text-center text-sm text-gray-400">No files uploaded yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $media->links() }}
    </div>
</x-layouts.admin>
