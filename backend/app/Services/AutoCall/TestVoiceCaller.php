<?php

namespace App\Services\AutoCall;

use Illuminate\Support\Facades\Log;

/**
 * টেস্ট মোড: কোনো আসল কল যায় না, শুধু লগে লেখে।
 * অর্ডার পাতার "Auto call" কার্ড থেকে কাস্টমারের চাপা (১/২/৩/না ধরা) নকল করে পুরো ব্যবস্থা দেখা যায়।
 */
class TestVoiceCaller implements VoiceCaller
{
    public function call(string $phone, string $message, string $reference): array
    {
        Log::info('[auto-call test] '.substr($phone, 0, 3).'*****'.substr($phone, -3).' ref='.$reference.' message='.$message);

        return ['ok' => true, 'ref' => 'test-'.$reference, 'error' => null];
    }
}
