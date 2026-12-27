<x-public-page title="Offer SMS">
    <div class="card">
        @if ($done)
            <h1>You will not get offer SMS</h1>
            <p class="muted">We will not send offers to {{ $phone }} any more. You still get SMS about your own orders and payments.</p>
        @else
            <h1>Stop offer SMS?</h1>
            <p class="muted">We will not send offers to {{ $phone }} any more. SMS about your own orders and payments will still come.</p>
            <form method="post">@csrf<button type="submit">Stop offer SMS</button></form>
        @endif
    </div>
</x-public-page>
