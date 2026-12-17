@php
    $isPurchasePopup = request()->routeIs('admin.oncologicos.laboratory.purchase-orders.create') && request()->boolean('purchase_popup');
    $isRequestCreationPopup = request()->routeIs('admin.nutricionales.solicitudes.create', 'admin.oncologicos.solicitudes.create') && request()->boolean('request_popup');
    $isNutritionDetailPopup = request()->routeIs('admin.nutricionales.solicitudes.show') && request()->boolean('detail_popup');
    $isWorkflowPage = $isPurchasePopup || $isRequestCreationPopup || $isNutritionDetailPopup || (request()->routeIs('admin.oncologicos.mezclas.edit', 'admin.nutricionales.solicitudes.edit', 'admin.solicitudes.ajustes.show')
        && (request()->boolean('approval_popup') || request()->boolean('dispensing_popup')));
    $workflowCompleted = $isWorkflowPage && !$isPurchasePopup && !$isRequestCreationPopup && !$isNutritionDetailPopup && (session('approval_popup_done') || session('dispensing_popup_done'));
    $workflowPageConfig = [
        'embedded' => $isWorkflowPage,
        'requestCreation' => $isRequestCreationPopup,
        'requestCreated' => $isRequestCreationPopup && \App\Support\RequestCreationPopup::completed(request()),
        'completed' => (bool) $workflowCompleted,
        'waitForConfirmation' => (bool) ($workflowCompleted && (session('success') || session('swal'))),
        'returnTo' => session('approval_popup_return_to') ?: session('dispensing_popup_return_to'),
    ];
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Central de Mezclas</title>

    @if ($isWorkflowPage)
        <script>
            if (window.parent !== window || (@json($isRequestCreationPopup) && typeof window.ReactNativeWebView?.postMessage === 'function')) {
                document.documentElement.classList.add('workflow-embedded');
            }
        </script>
    @endif

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    {{-- Font Awesome --}}
    <script src="https://kit.fontawesome.com/b023f039d3.js" crossorigin="anonymous"></script>
    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <!-- Scripts sweetalert2 -->
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <!-- Styles -->
    <link rel="stylesheet" href="https://cdn.datatables.net/2.0.8/css/dataTables.dataTables.css" />

    @livewireStyles

    @stack('css')

</head>

{{-- con x-data le digo que voy a trabajar con los alpine --}}

<body class="font-sans antialiased bg-slate-100 text-slate-900 sm:overflow-auto" :class="{ 'overflow-hidden': open }" x-data="{ open: false }">


    @unless ($isWorkflowPage)
        @include('layouts.includes.admin.nav')

        @include('layouts.includes.admin.aside')
    @endunless

    <main @class(['admin-page', 'sm:ml-44' => ! $isWorkflowPage, 'workflow-page' => $isWorkflowPage, 'purchase-popup-page' => $isPurchasePopup, 'request-creation-page' => $isRequestCreationPopup, 'nutrition-detail-page' => $isNutritionDetailPopup])>
        <div class="admin-content">
            @unless ($isNutritionDetailPopup)
                @include('admin.instituciones.partials.portal-banner')
            @endunless
            {{ $slot }}
        </div>
    </main>
    <div x-show="open" x-on:click="open=false"
        style="display: none"class="bg-gray-900/50 dark:bg-gray-900/80 fixed inset-0 z-30 sm:hidden"></div>
    @stack('modals')

    @unless ($isWorkflowPage)
        @include('layouts.includes.workflow-modal')
        @include('admin.solicitudes._messages-dialog')
    @endunless
    <script type="application/json" id="workflow-page-config">@json($workflowPageConfig, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)</script>

    @include('layouts.includes.livewire-scripts')

    @if (session('swal'))
        <script>
            let swalConfig = @json(session('swal'));
            const swalRedirectUrl = swalConfig.redirectUrl ?? null;
            delete swalConfig.redirectUrl;

            swalConfig = {
                ...swalConfig, // Extiende la configuración existente
                confirmButtonText: swalConfig.confirmButtonText ?? 'Aceptar',
                cancelButtonText: 'Cancelar',
                showCancelButton: swalConfig.showCancelButton ?? true,
                customClass: {
                    confirmButton: 'swal-button-confirm',
                    cancelButton: 'swal-button-cancel'
                }
            };

            Swal.fire(swalConfig).then((result) => {
                document.dispatchEvent(new CustomEvent('workflow-popup-dialog-closed'));

                if (result.isConfirmed && swalRedirectUrl) {
                    window.location.href = swalRedirectUrl;
                }
            });
        </script>
    @endif
    @auth
        <script>
            window.onload = function() {
                Echo.private('App.Models.User.' + {{ auth()->id() }})
                    .notification((notification) => {
                        console.log(notification.type);
                    });
            }
        </script>

    @endauth
    @stack('js')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"
        integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g=="
        crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://cdn.datatables.net/2.0.8/js/dataTables.js"></script>
    <script>
        (function() {
            let stickyHorizontalScrollFrame = null;
            let livewireStickyHookRegistered = false;

            function syncStickyProxy(source, proxy, fromSource) {
                if (fromSource) {
                    if (Math.abs(proxy.scrollLeft - source.scrollLeft) > 1) {
                        proxy.scrollLeft = source.scrollLeft;
                    }
                    return;
                }

                if (Math.abs(source.scrollLeft - proxy.scrollLeft) > 1) {
                    source.scrollLeft = proxy.scrollLeft;
                }
            }

            function ensureStickyHorizontalScroll(root = document) {
                const selectors = [
                    '.admin-content .overflow-x-auto:not([data-disable-sticky-x]):not([data-sticky-x-position="viewport"])',
                    '.admin-content .billing-table-scroll:not([data-sticky-x-position="viewport"])'
                ];

                root.querySelectorAll(selectors.join(', ')).forEach((source) => {
                    if (source.dataset.stickyXReady === '1') {
                        if (source._stickyXProxy?.isConnected && typeof source._stickyXRefresh === 'function') {
                            source._stickyXRefresh();
                            return;
                        }

                        delete source.dataset.stickyXReady;
                    }

                    const parent = source.parentElement;
                    if (!parent) return;

                    const isViewportFixed = source.dataset.stickyXPosition === 'viewport';
                    const proxy = document.createElement('div');
                    proxy.className = 'sticky-x-proxy is-hidden';
                    proxy.classList.toggle('is-viewport-fixed', isViewportFixed);
                    proxy.innerHTML = '<div class="sticky-x-proxy-track"></div>';

                    parent.insertBefore(proxy, source.nextSibling);

                    const track = proxy.firstElementChild;
                    source.dataset.stickyXReady = '1';
                    source.classList.add('sticky-x-source', 'is-sticky-x-managed');

                    let syncingFromSource = false;
                    let syncingFromProxy = false;

                    const refresh = () => {
                        const needsScroll = source.scrollWidth > source.clientWidth + 2;
                        let shouldShow = needsScroll;

                        if (isViewportFixed) {
                            const sourceRect = source.getBoundingClientRect();
                            const left = Math.max(0, sourceRect.left);
                            const right = Math.min(window.innerWidth, sourceRect.right);
                            const visibleWidth = Math.max(0, right - left);
                            const intersectsViewport = sourceRect.top < window.innerHeight && sourceRect.bottom > 0;

                            proxy.style.left = `${left}px`;
                            proxy.style.width = `${visibleWidth}px`;
                            shouldShow = needsScroll && intersectsViewport && visibleWidth > 24;
                        }

                        proxy.classList.toggle('is-hidden', !shouldShow);
                        track.style.width = `${source.scrollWidth}px`;

                        if (shouldShow) {
                            proxy.scrollLeft = source.scrollLeft;
                        }
                    };

                    source.addEventListener('scroll', () => {
                        if (syncingFromProxy) return;
                        syncingFromSource = true;
                        syncStickyProxy(source, proxy, true);
                        syncingFromSource = false;
                    }, {
                        passive: true
                    });

                    proxy.addEventListener('scroll', () => {
                        if (syncingFromSource) return;
                        syncingFromProxy = true;
                        syncStickyProxy(source, proxy, false);
                        syncingFromProxy = false;
                    }, {
                        passive: true
                    });

                    if (window.ResizeObserver) {
                        const observer = new ResizeObserver(() => refresh());
                        observer.observe(source);
                        if (source.firstElementChild) {
                            observer.observe(source.firstElementChild);
                        }
                    }

                    source._stickyXRefresh = refresh;
                    source._stickyXProxy = proxy;
                    refresh();
                });
            }

            function scheduleStickyHorizontalScroll() {
                window.cancelAnimationFrame(stickyHorizontalScrollFrame);
                stickyHorizontalScrollFrame = window.requestAnimationFrame(() => {
                    ensureStickyHorizontalScroll();
                });
            }

            function registerLivewireStickyHook() {
                if (!window.Livewire || livewireStickyHookRegistered || typeof window.Livewire.hook !== 'function') {
                    return;
                }

                livewireStickyHookRegistered = true;
                window.Livewire.hook('message.processed', scheduleStickyHorizontalScroll);
                window.Livewire.hook('morph.updated', scheduleStickyHorizontalScroll);
            }

            document.addEventListener('DOMContentLoaded', () => {
                ensureStickyHorizontalScroll();
                registerLivewireStickyHook();
            });

            window.addEventListener('resize', scheduleStickyHorizontalScroll, { passive: true });
            window.addEventListener('scroll', scheduleStickyHorizontalScroll, { passive: true });

            document.addEventListener('livewire:init', () => {
                registerLivewireStickyHook();
            });
            document.addEventListener('livewire:navigated', scheduleStickyHorizontalScroll);
        })();
    </script>
    <font></font>


</body>

</html>
