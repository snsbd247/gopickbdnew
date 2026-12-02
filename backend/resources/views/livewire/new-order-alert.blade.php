<div wire:poll.15s.keep-alive="check" x-data x-on:nr-new-order.window="window.nrBeep && window.nrBeep()" style="display:none">
    @script
    <script>
        window.nrBeep = window.nrBeep || function () {
            try {
                const ctx = new (window.AudioContext || window.webkitAudioContext)();
                [0, 0.18].forEach((t, i) => {
                    const o = ctx.createOscillator(), g = ctx.createGain();
                    o.frequency.value = i ? 1046 : 784; o.type = 'sine';
                    g.gain.setValueAtTime(0.0001, ctx.currentTime + t);
                    g.gain.exponentialRampToValueAtTime(0.25, ctx.currentTime + t + 0.02);
                    g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + t + 0.16);
                    o.connect(g).connect(ctx.destination); o.start(ctx.currentTime + t); o.stop(ctx.currentTime + t + 0.18);
                });
            } catch (e) {}
        };
    </script>
    @endscript
</div>
