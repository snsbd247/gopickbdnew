{{-- Quotation-এর কাস্টমার পাতা (/q/{token}): উপরে অবস্থা আর Accept / Reject — ছাপায় আসে না --}}
<meta name="robots" content="noindex, nofollow">
<style>
    .qa { max-width: 190mm; margin: 12px auto; padding: 14px 16px; border-radius: 10px; background: #faf6f8; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between; }
    .qa form { display: flex; gap: 8px; flex-wrap: wrap; }
    .qa button { min-height: 44px; padding: 0 18px; border-radius: 8px; border: 1px solid #d6cdd2; background: #fff; font: inherit; font-weight: 600; cursor: pointer; }
    .qa button.yes { background: #14663A; border-color: #14663A; color: #fff; }
    @media (max-width: 600px) { .grid { grid-template-columns: 1fr; } .top { flex-direction: column; gap: 10px; } .top > div:last-child { text-align: left !important; } th, td { padding: 6px 4px; } .totals { width: 100%; } }
    @media print { .qa { display: none; } }
</style>
<div class="qa">
    <div>
        @if (session('msg'))<strong>{{ session('msg') }}</strong>
        @elseif ($state === 'sent')<strong>Please check this quotation and tell us your answer.</strong>
        @elseif ($state === 'accepted')<strong style="color:#14663A">You accepted this quotation.</strong>
        @elseif ($state === 'rejected')<strong>You said no to this quotation.</strong>
        @elseif ($state === 'converted')<strong style="color:#14663A">Your order is placed. Thank you!</strong>
        @else<strong style="color:#B3261E">This quotation has expired. Please call us for a new price.</strong>
        @endif
    </div>
    <form method="post" action="{{ url('/q/'.$q->token) }}">
        @csrf
        @if ($state === 'sent')
            <button class="yes" name="answer" value="accept">Accept</button>
            <button name="answer" value="reject" onclick="return confirm('Reject this quotation?')">Reject</button>
        @endif
        <button type="button" onclick="window.print()">Print</button>
    </form>
</div>
