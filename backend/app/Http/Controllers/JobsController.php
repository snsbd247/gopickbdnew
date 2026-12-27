<?php

namespace App\Http\Controllers;

use App\Models\JobPost;
use App\Services\Recruitment\Recruitment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** পাবলিক চাকরির পাতা: /jobs আর /jobs/{slug} (আবেদন, CV private) */
class JobsController extends Controller
{
    public function index(): Response
    {
        abort_unless(Recruitment::on(), 404);

        return response()->view('jobs.index', ['jobs' => JobPost::taking()->with('department')->orderByDesc('id')->get()]);
    }

    private function post(string $slug): JobPost
    {
        abort_unless(Recruitment::on(), 404);

        return JobPost::taking()->where('slug', $slug)->firstOrFail();
    }

    public function show(string $slug): Response
    {
        return response()->view('jobs.show', ['job' => $this->post($slug), 'done' => session('applied') === $slug])->header('Cache-Control', 'no-store, private');
    }

    public function apply(Request $r, string $slug, Recruitment $s): RedirectResponse
    {
        $p = $this->post($slug);
        if (filled($r->input('website'))) {
            return redirect('/jobs/'.$slug)->with('applied', $slug); // লুকানো ঘর: শুধু বট পূরণ করে
        }
        $d = $r->validate([
            'name' => ['required', 'string', 'max:120'], 'phone' => ['required', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:191'], 'address' => ['nullable', 'string', 'max:300'],
            'experience' => ['nullable', 'string', 'max:100'], 'expected_salary' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'about' => ['nullable', 'string', 'max:3000'],
            'cv' => ['nullable', 'file', 'mimes:pdf,doc,docx,jpg,jpeg,png', 'max:5120'],
        ], ['cv.mimes' => 'The CV must be a PDF, Word file or picture.', 'cv.max' => 'The CV must be smaller than 5 MB.', 'cv.uploaded' => 'The CV could not be sent. It must be smaller than 5 MB.']);
        try {
            $s->apply($p, $d, $r->file('cv'));
        } catch (RuntimeException $e) {
            return redirect('/jobs/'.$slug.'#apply')->withErrors(['phone' => $e->getMessage()])->withInput($r->except('cv'));
        }

        return redirect('/jobs/'.$slug)->with('applied', $slug);
    }
}
