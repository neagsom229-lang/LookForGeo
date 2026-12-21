const fs=require('fs');
const p='app/Http/Controllers/AnalysisController.php';
let s=fs.readFileSync(p,'utf8');
const start=s.indexOf("public function fetchImage(Request $request)");
const end=s.indexOf("    /**\n     * Storage decision for uploads:");
if(start<0||end<0){console.error('NOTFOUND', start, end); process.exit(2);}
const before=s.lastIndexOf('/**', start);
const rep=`    /**
     * Fetch image from a remote URL through SSRF-safe transport.
     */
    public function fetchImage(Request $request, SafeRemoteImageFetcher $fetcher)
    {
        if (! auth()->check()) {
            return response()->json([
                'success' => false,
                'message' => 'Please login to fetch images.',
            ], 401);
        }

        $request->validate(['url' => 'required|url']);

        try {
            $result = $fetcher->fetch((string) $request->input('url'));

            return response()->json([
                'success' => true,
                'image_data' => base64_encode($result->bytes),
                'mime_type' => $result->mimeType,
                'filename' => 'url_'.time().'.'.$result->extension,
            ]);
        } catch (RemoteFetchException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->publicMessage,
            ], $e->status);
        } catch (\\Throwable $e) {
            Log::warning('URL fetch error: '.SecretSanitizer::redact($e->getMessage()));

            return response()->json([
                'success' => false,
                'message' => 'Could not fetch that image. Please retry.',
            ], 500);
        }
    }

`;
fs.writeFileSync(p, s.slice(0,before)+rep+s.slice(end));
console.log('ok');
