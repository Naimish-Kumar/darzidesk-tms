@php
    $DefaultCustomPage = DefaultCustomPage();
    $copyright = getSettingsValByName('copyright');
    $admin_logo = getSettingsValByName('company_logo');
    $lightLogo = getSettingsValByName('light_logo');
@endphp
<footer class="pc-footer">
    <div class="footer-wrapper container-fluid">
        <div class="row">
            <div class="col-sm-6 my-1">
                <p class="m-0">
                    @if (!empty($copyright))
                        {{ $copyright }}
                    @else
                        {{ __('Copyright') }} {{ date('Y') }} © {{ env('APP_NAME') }}
                        {{ __('All rights reserved') }}.
                    @endif
                </p>
            </div>
            <div class="col-sm-6 ms-auto my-1">
                <ul class="list-inline footer-link mb-0 justify-content-sm-end d-flex">
                    @foreach ($DefaultCustomPage as $item)
                        <li class="list-inline-item"><a href="{{ route('page', $item->slug) }}"
                                target="_blank">{{ $item->title }}</a></li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</footer>
<script src="{{ asset('js/jquery.js') }}"></script>
<!-- Required Js -->
<script src="{{ asset('assets/js/plugins/popper.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/simplebar.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/bootstrap.min.js') }}"></script>
<script src="{{ asset('assets/js/fonts/custom-font.js') }}"></script>
<script src="{{ asset('assets/js/daterangepicker/moment.min.js')}}"></script>
<script src="{{ asset('assets/js/daterangepicker/daterangepicker.min.js')}}"></script>

<script>
    var lightLogo = "{{ asset(Storage::url('upload/logo')) . '/' . $lightLogo }}";
    var logo = "{{ asset(Storage::url('upload/logo')) . '/' . $admin_logo }}";
</script>
<script src="{{ asset('assets/js/pcoded.js') }}"></script>
<script src="{{ asset('assets/js/plugins/feather.min.js') }}"></script>


<!-- datatable Js -->
<script src="{{ asset('assets/js/plugins/dataTables.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/dataTables.bootstrap5.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/buttons.colVis.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/buttons.print.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/pdfmake.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/jszip.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/dataTables.buttons.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/vfs_fonts.js') }}"></script>
<script src="{{ asset('assets/js/plugins/buttons.html5.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/buttons.bootstrap5.min.js') }}"></script>
<script src="{{ asset('assets/js/select2/select2.js')}}"></script>
<script src="{{ asset('assets/js/select2/select2.min.js')}}"></script>
<script>
    font_change("{{ $settings['layout_font'] }}");
</script>

<script>
    change_box_container("{{ $settings['layout_width'] }}");
</script>


<!-- [Page Specific JS] start -->
<!-- bootstrap-datepicker -->
<script src="{{ asset('assets/js/plugins/datepicker-full.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/apexcharts.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/peity-vanilla.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/sweetalert2.all.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/notifier.js') }}"></script>
<script src="{{ asset('assets/js/plugins/choices.min.js') }}"></script>
<script src="{{ asset('assets/js/plugins/ckeditor/classic/ckeditor.js') }}"></script>

<!-- [Page Specific JS] end -->
{{-- Auto-add tooltip attributes for collapsed sidebar --}}
<script>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.pc-sidebar .pc-navbar > .pc-item > .pc-link').forEach(function(link) {
            var textEl = link.querySelector('.pc-mtext');
            if (textEl) {
                link.setAttribute('data-dd-tooltip', textEl.textContent.trim());
            }
        });
    });
</script>

@stack('script-page')

<script>
    var successImg = '{{ asset('assets/images/notification/ok-48.png') }}';
    var errorImg = '{{ asset('assets/images/notification/high_priority-48.png') }}';
    var custom_color = '{{ asset('assets/css/custom-color.css') }}';
    var style_preset = '{{ asset('assets/css/style-preset.css') }}';
</script>
<script src="{{ asset('js/custom.js') }}"></script>
<script src="{{ asset('js/theme-color.js') }}"></script>
<script src="https://js.pusher.com/8.2.0/pusher.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var pusherAppKey = "{{ config('broadcasting.connections.pusher.key', env('PUSHER_APP_KEY', '')) }}";
        var pusherCluster = "{{ config('broadcasting.connections.pusher.options.cluster', env('PUSHER_APP_CLUSTER', 'mt1')) }}";
        var tenantId = "{{ auth()->user()?->parent_id ?? 1 }}";

        if (pusherAppKey && typeof Pusher !== 'undefined') {
            try {
                var pusher = new Pusher(pusherAppKey, {
                    cluster: pusherCluster,
                    encrypted: true
                });

                var channel = pusher.subscribe('tenant.' + tenantId);

                channel.bind('notification.live', function(data) {
                    if (typeof notifier !== 'undefined') {
                        notifier.show(data.title || 'Notification', data.message || '', 'info', successImg, 5000);
                    }
                });

                channel.bind('order.status.updated', function(data) {
                    if (typeof notifier !== 'undefined') {
                        var msg = 'Order #' + (data.order_number || data.order_id) + ' status updated to ' + data.status;
                        notifier.show('Order Update', msg, 'success', successImg, 6000);
                    }

                    // Dynamically refresh order cards or table rows if present on screen
                    if (typeof window.fetchDashboardStats === 'function') {
                        window.fetchDashboardStats();
                    }
                });
            } catch (err) {
                console.log('Pusher client setup fallback:', err);
            }
        }
    });
</script>
@if ($statusMessage = Session::get('success'))
    <script>
        notifier.show('Success!', {!! json_encode(e($statusMessage), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}, 'success',
            successImg, 4000);
    </script>
@endif
@if ($statusMessage = Session::get('error'))
    <script>
        notifier.show('Error!', {!! json_encode(e($statusMessage), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!}, 'error',
            errorImg, 4000);
    </script>
@endif
