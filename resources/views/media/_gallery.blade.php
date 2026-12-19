{{-- Photo gallery with upload / delete. Include with ['mediaType' => 'order'|'measurement'|'customer', 'mediaItem' => $model]. --}}
@php
    $galleryUser = \Auth::user();
    $galleryPhotos = \App\Models\Media::with('uploader')
        ->where('parent_id', parentId())
        ->where('attachable_type', $mediaItem->getMorphClass())
        ->where('attachable_id', $mediaItem->getKey())
        ->orderBy('id')
        ->get();
    $galleryCanView = \App\Services\MediaAccess::canView($galleryUser, $mediaType, $mediaItem);
    $galleryCanUpload = \App\Services\MediaAccess::canUpload($galleryUser, $mediaType, $mediaItem, \App\Services\MediaAccess::DEFAULT_KIND[$mediaType])
        || \App\Services\MediaAccess::canUpload($galleryUser, $mediaType, $mediaItem, 'finished');
    $galleryKinds = $mediaType === 'order'
        ? ['reference', 'fabric', 'fitting', 'finished']
        : ($mediaType === 'measurement' ? ['measurement', 'reference'] : ['customer', 'fabric', 'reference']);
@endphp
@if ($galleryCanView)
    <div class="card d-print-none mt-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">{{ __('Photos') }} <span class="text-muted f-12">({{ $galleryPhotos->count() }}/{{ \App\Models\Media::MAX_PER_ITEM }})</span></h5>
        </div>
        <div class="card-body">
            @if ($galleryCanUpload && $galleryPhotos->count() < \App\Models\Media::MAX_PER_ITEM)
                <form method="POST" action="{{ route('media.upload', ['type' => $mediaType, 'id' => $mediaItem->getKey()]) }}"
                    enctype="multipart/form-data" class="row g-2 align-items-end mb-3">
                    @csrf
                    <div class="col-md-5">
                        <label class="form-label">{{ __('Photos') }}</label>
                        <input type="file" name="photos[]" class="form-control" accept="image/jpeg,image/png,image/webp" multiple required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ __('Type') }}</label>
                        <select name="kind" class="form-control">
                            @foreach ($galleryKinds as $k)
                                <option value="{{ $k }}">{{ __(ucfirst($k)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ __('Caption') }}</label>
                        <input type="text" name="caption" maxlength="255" class="form-control">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-primary w-100">{{ __('Upload') }}</button>
                    </div>
                    <div class="col-12"><small class="text-muted">{{ __('JPG, PNG or WebP, up to 8 MB each.') }}</small></div>
                </form>
            @endif

            <div class="row g-3">
                @forelse ($galleryPhotos as $photo)
                    <div class="col-6 col-md-3 col-xl-2">
                        <div class="border rounded p-1 h-100 d-flex flex-column">
                            <a href="{{ $photo->url() }}" target="_blank" rel="noopener">
                                <img src="{{ $photo->thumbUrl() }}" alt="{{ $photo->caption ?? $photo->kind }}" class="img-fluid rounded" loading="lazy"
                                    style="width:100%; height:130px; object-fit:cover;">
                            </a>
                            <div class="small mt-1">
                                <span class="badge bg-light-primary text-primary">{{ __(ucfirst($photo->kind)) }}</span>
                                @if ($photo->caption)
                                    <div class="text-muted text-truncate" title="{{ $photo->caption }}">{{ $photo->caption }}</div>
                                @endif
                            </div>
                            @if (\App\Services\MediaAccess::canDelete($galleryUser, $photo))
                                <form method="POST" action="{{ route('media.destroy', $photo->id) }}" class="mt-auto pt-1"
                                    onsubmit="return confirm('{{ __('Delete this photo?') }}');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-link-danger p-0">
                                        <i class="ti ti-trash"></i> {{ __('Delete') }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="col-12 text-center text-muted py-3">{{ __('No photos yet.') }}</div>
                @endforelse
            </div>
        </div>
    </div>
@endif
