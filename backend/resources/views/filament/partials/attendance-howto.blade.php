{{-- হাজিরা মেশিন সংযোগের নির্দেশনা (মডিউল biometric) --}}
<div class="nr-bio-howto" style="display:grid;gap:.9rem;font-size:.9rem;line-height:1.55">
    <ol style="list-style:decimal;padding-left:1.2rem;display:grid;gap:.45rem">
        <li>Connect the machine to the internet with a LAN cable (the office router).</li>
        <li><b>Add machine</b> here with its serial number (SN).</li>
        <li>On the machine: <b>Menu → COMM → Cloud Server Setting</b> (some machines: <b>ADMS</b>):
            <ul style="list-style:disc;padding-left:1.2rem;margin-top:.3rem">
                <li>Enable Domain Name: <b>ON</b></li>
                <li>Server Address: <code style="font-weight:700">{{ $host }}</code></li>
                <li>Server Port: <b>80</b> &nbsp;(HTTPS: OFF)</li>
                <li>Enable Proxy Server: OFF</li>
            </ul>
        </li>
        <li>Restart the machine. In a minute the list shows <b>Online</b>; the machine sends its old punches too.</li>
        <li>Open each employee and fill <b>Machine user ID</b> = the user number on the machine. Their punches become attendance: first punch = check-in, last = check-out.</li>
    </ol>
    <div style="border-top:1px solid #e5e7eb;padding-top:.8rem">
        <b>No "Cloud Server" menu? Let this site read the machine:</b>
        <ol style="list-style:decimal;padding-left:1.2rem;display:grid;gap:.35rem;margin-top:.35rem">
            <li>Ask your internet provider for a <b>static (real) public IP</b>.</li>
            <li>On the machine: <b>COMM → PC Connection → Comm Key</b> = a 6-digit number (not 0).</li>
            <li>On the office router: <b>port forward</b> TCP 4370 → the machine's IP (COMM → Ethernet → IP Address), port 4370.</li>
            <li>Here: edit the machine → "Server reads the machine", the public IP, port and the same Comm Key → <b>Read now</b>. After that it reads by itself every 5 minutes.</li>
        </ol>
    </div>
    <p style="color:#6b7280">No internet at the machine? Use <b>Upload USB file</b> (USB Manager → Download → Attendance data).</p>
    @if ($unknown)
        <div style="border:1px solid #f59e0b;background:#fffbeb;border-radius:.6rem;padding:.7rem .9rem">
            <b>Machines that tried to connect but are not in the list:</b>
            <ul style="margin-top:.3rem">
                @foreach ($unknown as $sn => $u)
                    <li><code>{{ $sn }}</code> — {{ \Illuminate\Support\Carbon::parse($u['at'])->diffForHumans() }}</li>
                @endforeach
            </ul>
            Add it with this serial number to accept its punches.
        </div>
    @endif
</div>
