<?php

namespace App\Http\Controllers;

use App\Services\CVAnalyserService;
use App\Services\ResumeParser;
use App\Services\CVAnalysisCache;
use Illuminate\Http\Request;

class CVAnalyserController extends Controller
{
    public function analyze(
        Request $request,
        ResumeParser $parser,
        CVAnalyserService $analyser,
        CVAnalysisCache $cache
    ) {
        $request->validate([
            'resume' => 'required|mimes:pdf,doc,docx|max:5120',
        ]);

        $user = $request->user();

        /*
        |--------------------------------------------------------------------------
        | Determine analysis level
        |--------------------------------------------------------------------------
        */

        $hasPremiumSubscription =
            $user?->hasActivePremiumSubscription() ?? false;

        $hasPremiumCredits =
            ($user?->availablePremiumCredits() ?? 0) > 0;

        $isPremium = $hasPremiumSubscription || $hasPremiumCredits;

        /*
        |--------------------------------------------------------------------------
        | Extract resume text
        |--------------------------------------------------------------------------
        */

        try {

            $resumeText = $parser->extract(
                $request->file('resume')
            );

        } catch (\RuntimeException $e) {

            return back()
                ->withInput()
                ->withErrors([
                    'resume' => $e->getMessage(),
                ]);
        }

        if (empty(trim($resumeText))) {
            return back()
                ->withInput()
                ->withErrors([
                    'resume' => 'Unable to extract text from the uploaded resume.',
                ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Check Redis cache
        |--------------------------------------------------------------------------
        */

        $cachedResult = $cache->get(
            $resumeText,
            $isPremium
        );

        if ($cachedResult !== null) {

            // Consume credit only if user doesn't have an active subscription
            if ($user && !$hasPremiumSubscription && $hasPremiumCredits) {
                $user->consumePremiumCredit();
            }

            return redirect()
                ->route('CVAnalyzer.response')
                ->with([
                    'result' => $cachedResult,
                    'isPremium' => $isPremium,
                ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Generate analysis with Gemini
        |--------------------------------------------------------------------------
        */

        try {

            $result = $analyser->analyze(
                $resumeText,
                $isPremium
            );

            /*
            |--------------------------------------------------------------------------
            | Store result in Redis
            |--------------------------------------------------------------------------
            */

            $cache->put(
                $resumeText,
                $isPremium,
                $result
            );

            /*
            |--------------------------------------------------------------------------
            | Consume premium credit
            |--------------------------------------------------------------------------
            */

            if ($user && !$hasPremiumSubscription && $hasPremiumCredits) {
                $user->consumePremiumCredit();
            }

            return redirect()
                ->route('CVAnalyzer.response')
                ->with([
                    'result' => $result,
                    'isPremium' => $isPremium,
                ]);

        } catch (\Throwable $e) {

            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'ai' => 'Failed to analyze your resume. Please try again.',
                ]);
        }
    }
}
