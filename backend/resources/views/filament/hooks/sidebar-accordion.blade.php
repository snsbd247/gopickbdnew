@php
    // সাইডবার অ্যাকর্ডিয়ন (মালিকের নির্দেশ, 2026-12-02): সব সাবমেনু বন্ধ, শুধু চলতি পেজের গ্রুপ খোলা;
    // একটা খুললে বাকিগুলো বন্ধ হয়ে যায়।
    $groups = collect(filament()->getNavigation())->filter(fn ($g) => filled($g->getLabel()) && $g->isCollapsible());
    $closed = $groups->reject(fn ($g) => $g->isActive())->map(fn ($g) => $g->getLabel())->values()->all();
    $all = $groups->map(fn ($g) => $g->getLabel())->values()->all();
@endphp
<script>
    localStorage.setItem('collapsedGroups', JSON.stringify(@js($closed)));
    window.nrSidebarGroups = @js($all);
    if (!window.nrAccordionReady) {
        window.nrAccordionReady = true;
        document.addEventListener('alpine:initialized', () => {
            const s = window.Alpine.store('sidebar');
            if (!s) return;
            s.collapsedGroups = JSON.parse(localStorage.getItem('collapsedGroups') || '[]');
            const toggle = s.toggleCollapsedGroup.bind(s);
            s.toggleCollapsedGroup = function (group) {
                const opening = this.collapsedGroups.includes(group);
                toggle(group);
                if (opening) {
                    this.collapsedGroups = Array.from(new Set(this.collapsedGroups.concat(
                        (window.nrSidebarGroups || []).filter((g) => g !== group)
                    )));
                }
            };
        });
    }
</script>
