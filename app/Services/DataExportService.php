<?php

namespace App\Services;

use App\Models\User;
use App\Http\Resources\EventResource;
use App\Http\Resources\SeriesResource;
use App\Http\Resources\EntityResource;
use App\Http\Resources\PostResource;
use App\Http\Resources\CommentResource;
use App\Http\Resources\PhotoResource;
use App\Http\Resources\BlogResource;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use ZipArchive;

class DataExportService
{
    /** How long a download link works, and how long the clean-up keeps the zip. */
    public const KEEP_DAYS = 7;

    protected ?string $privateExportRoot = null;

    /**
     * Generate a complete data export for a user
     *
     * @param User $user
     * @return array Returns array with 'zipPath' and 'filename'
     */
    public function generateExport(User $user): array
    {
        $exportData = $this->aggregateUserData($user);

        $exportsRoot = $this->getPrivateExportRoot();
        $this->ensureDirectoryExists($exportsRoot);
        $this->ensureDirectoryExists($exportsRoot . '/tmp');
        
        // Create a unique directory for this export
        $exportId = uniqid('export_' . $user->id . '_', true);
        $exportDir = $exportsRoot . '/tmp/' . $exportId;
        $this->ensureDirectoryExists($exportDir);
        
        $zipFilename = 'user_data_export_' . uniqid('', true) . '.zip';
        $zipPath = $exportsRoot . '/' . $zipFilename;

        try {
            // Write JSON files
            $this->writeJsonFile($exportDir . '/events.json', $exportData['events']);
            $this->writeJsonFile($exportDir . '/series.json', $exportData['series']);
            $this->writeJsonFile($exportDir . '/entities.json', $exportData['entities']);
            $this->writeJsonFile($exportDir . '/posts.json', $exportData['posts']);
            $this->writeJsonFile($exportDir . '/comments.json', $exportData['comments']);
            $this->writeJsonFile($exportDir . '/blogs.json', $exportData['blogs']);
            $this->writeJsonFile($exportDir . '/follows.json', $exportData['follows']);
            $this->writeJsonFile($exportDir . '/event_responses.json', $exportData['event_responses']);
            $this->writeJsonFile($exportDir . '/survey_responses.json', $exportData['survey_responses']);
            $this->writeJsonFile($exportDir . '/profile.json', $exportData['profile']);
            $this->writeJsonFile($exportDir . '/photos_metadata.json', $exportData['photos']);
            $this->writeJsonFile($exportDir . '/constants.json', $exportData['constants']);

            $this->createZipArchive($exportDir, $zipPath);
        } finally {
            // the working folder holds the data unzipped: it goes whether or not the zip was made
            $this->deleteDirectory($exportDir);
        }

        return [
            'zipPath' => $zipPath,
            'filename' => $zipFilename,
        ];
    }
    
    /**
     * Aggregate all user data into arrays
     *
     * @param User $user
     * @return array
     */
    protected function aggregateUserData(User $user): array
    {
        // Events created by user
        $events = $user->events()->with(['eventType', 'eventStatus', 'visibility', 'venue', 'entities', 'tags', 'series'])->get();
        $eventsData = EventResource::collection($events)->resolve();
        
        // Series created by user
        $series = $user->series()->with(['occurrenceType', 'venue', 'entities', 'tags'])->get();
        $seriesData = SeriesResource::collection($series)->resolve();
        
        // Entities created by user (need to check if there's a created_by field)
        // the user's own, unlisted ones included
        $entities = \App\Models\Entity::withUnlisted()->where('created_by', $user->id)
            ->with(['entityType', 'entityStatus', 'tags', 'roles', 'aliases'])
            ->get();
        $entitiesData = EntityResource::collection($entities)->resolve();
        
        // Posts created by user
        $posts = \App\Models\Post::where('created_by', $user->id)
            ->with(['thread', 'user'])
            ->get();
        $postsData = PostResource::collection($posts)->resolve();
        
        // Comments created by user
        $comments = $user->comments()->with(['commentable'])->get();
        $commentsData = CommentResource::collection($comments)->resolve();
        
        // Blogs created by user (if exists)
        $blogs = [];
        if (class_exists('\App\Models\Blog')) {
            $blogsQuery = \App\Models\Blog::where('created_by', $user->id)->get();
            if (class_exists('\App\Http\Resources\BlogResource')) {
                $blogs = BlogResource::collection($blogsQuery)->resolve();
            }
        }
        
        // User follows (entities, tags, series, threads)
        $follows = [
            'entities' => $user->followedEntities()->get()->map(function ($entity) {
                return [
                    'id' => $entity->id,
                    'name' => $entity->name,
                    'slug' => $entity->slug,
                    'type' => $entity->entityType ? $entity->entityType->name : null,
                ];
            }),
            'tags' => $user->followedTags()->get()->map(function ($tag) {
                return [
                    'id' => $tag->id,
                    'name' => $tag->name,
                    'slug' => $tag->slug,
                ];
            }),
            'series' => $user->followedSeries()->get()->map(function ($series) {
                return [
                    'id' => $series->id,
                    'name' => $series->name,
                    'slug' => $series->slug,
                ];
            }),
            'threads' => $user->followedThreads()->get()->map(function ($thread) {
                return [
                    'id' => $thread->id,
                    'name' => $thread->name,
                    'slug' => $thread->slug ?? null,
                ];
            }),
        ];
        
        // Event responses (attending, interested, etc.)
        $eventResponses = $user->eventResponses()->with(['event', 'responseType'])->get()->map(function ($response) {
            return [
                'event_id' => $response->event_id,
                'event_name' => $response->event ? $response->event->name : null,
                'response_type' => $response->responseType ? $response->responseType->name : null,
                'created_at' => $response->created_at,
            ];
        });
        
        // User profile
        $profile = [
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'full_name' => $user->full_name,
            'created_at' => $user->created_at,
            'profile' => $user->profile ? [
                'first_name' => $user->profile->first_name,
                'last_name' => $user->profile->last_name,
                'bio' => $user->profile->bio,
                'location' => $user->profile->location,
                'setting_weekly_update' => $user->profile->setting_weekly_update,
                'setting_daily_update' => $user->profile->setting_daily_update,
                'setting_instant_update' => $user->profile->setting_instant_update,
                'setting_forum_update' => $user->profile->setting_forum_update,
                'setting_notify_threads_by_follow' => $user->profile->setting_notify_threads_by_follow,
                'setting_public_profile' => $user->profile->setting_public_profile,
                'setting_attending_update' => $user->profile->setting_attending_update,
                'setting_feedback_requests' => $user->profile->setting_feedback_requests,
            ] : null,
        ];

        // Feedback survey responses the user has submitted (issue #1998).
        // Private by default, so they must be covered by the personal export.
        $surveyResponses = $user->surveyResponses()
            ->with(['campaign', 'answers.question', 'subject'])
            ->get()
            ->map(function (\App\Models\SurveyResponse $response) {
                return [
                    'campaign' => $response->campaign->name,
                    'subject_type' => $response->subject_type ?: null,
                    'subject_name' => $response->subject->name ?? null,
                    'visibility' => $response->isPublic() ? 'public' : 'private',
                    'display_status' => $response->display_status,
                    'submitted_at' => $response->submitted_at,
                    'answers' => $response->answers->map(fn ($answer) => [
                        'question' => $answer->question->prompt,
                        'question_key' => $answer->question->key,
                        'value' => $answer->displayValue(),
                    ])->values()->all(),
                ];
            });
        
        // Photos associated with user (metadata only, images not included to keep file size manageable)
        $photos = $user->photos()->get();
        $photosData = PhotoResource::collection($photos)->resolve();
        
        // Constants/lookup data
        $constants = [
            'event_types' => \App\Models\EventType::all()->map(fn($et) => ['id' => $et->id, 'name' => $et->name]),
            'event_statuses' => \App\Models\EventStatus::all()->map(fn($es) => ['id' => $es->id, 'name' => $es->name]),
            'entity_types' => \App\Models\EntityType::all()->map(fn($et) => ['id' => $et->id, 'name' => $et->name]),
            'visibility_options' => \App\Models\Visibility::all()->map(fn($v) => ['id' => $v->id, 'name' => $v->name]),
            'response_types' => \App\Models\ResponseType::all()->map(fn($rt) => ['id' => $rt->id, 'name' => $rt->name]),
        ];
        
        return [
            'events' => $eventsData,
            'series' => $seriesData,
            'entities' => $entitiesData,
            'posts' => $postsData,
            'comments' => $commentsData,
            'blogs' => $blogs,
            'follows' => $follows,
            'event_responses' => $eventResponses,
            'survey_responses' => $surveyResponses,
            'profile' => $profile,
            'photos' => $photosData,
            'constants' => $constants,
        ];
    }
    
    /**
     * Write data to JSON file
     *
     * @param string $filepath
     * @param mixed $data
     */
    protected function writeJsonFile(string $filepath, $data): void
    {
        file_put_contents($filepath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }
    
    /**
     * Create a ZIP archive from directory
     *
     * @param string $sourceDir
     * @param string $zipPath
     */
    protected function createZipArchive(string $sourceDir, string $zipPath): void
    {
        $zip = new ZipArchive();
        
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new \Exception('Cannot create ZIP file');
        }
        
        // Add all files from source directory
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($sourceDir),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($files as $file) {
            if (!$file->isDir()) {
                $filePath = $file->getRealPath();
                $relativePath = substr($filePath, strlen($sourceDir) + 1);
                $zip->addFile($filePath, $relativePath);
            }
        }
        
        $zip->close();
    }
    
    /**
     * Recursively delete a directory
     *
     * @param string $dir
     */
    protected function deleteDirectory(string $dir): void
    {
        if (!file_exists($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->deleteDirectory($path) : unlink($path);
        }
        
        rmdir($dir);
    }
    
    /**
     * The link mailed to the user: the signed download route, good for seven
     * days. The zip is never put where the web server would hand it out to
     * anyone with the address.
     */
    public function getDownloadUrl(string $filename): string
    {
        return URL::temporarySignedRoute('exports.download', now()->addDays(self::KEEP_DAYS), [
            'filename' => $filename,
        ]);
    }

    /**
     * The zip behind a download link, wherever it was written.
     */
    public function findExportPath(string $filename): ?string
    {
        // a name only: the route takes no slashes, and nothing else should either
        if ($filename !== basename($filename)) {
            return null;
        }

        foreach ($this->privateExportRoots() as $directory) {
            if (is_file($directory . '/' . $filename)) {
                return $directory . '/' . $filename;
            }
        }

        return null;
    }

    /**
     * Where an export's zip may be kept out of public reach, in order of preference.
     *
     * @return list<string>
     */
    protected function privateExportRoots(): array
    {
        return [
            storage_path('framework/exports'),
            storage_path('app/exports'),
            sys_get_temp_dir() . '/events-tracker-exports',
        ];
    }

    /**
     * Every directory that can hold an export. Exports used to be copied to
     * public storage as well (#1702); that folder is still cleaned so no old
     * copy is left behind.
     *
     * @return list<string>
     */
    protected function exportDirectories(): array
    {
        return [...$this->privateExportRoots(), storage_path('app/public/exports')];
    }

    /**
     * Resolve a writable private export root.
     */
    protected function getPrivateExportRoot(): string
    {
        if ($this->privateExportRoot !== null) {
            return $this->privateExportRoot;
        }

        foreach ($this->privateExportRoots() as $candidate) {
            if ($this->ensureDirectoryExists($candidate, false) && $this->isDirectoryWritable($candidate)) {
                $this->privateExportRoot = $candidate;

                return $candidate;
            }
        }

        throw new \RuntimeException('No writable export directory available');
    }

    /**
     * Ensure directory exists.
     */
    protected function ensureDirectoryExists(string $directory, bool $throwOnFailure = true): bool
    {
        if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
            if ($throwOnFailure) {
                throw new \RuntimeException('Unable to create export directory: ' . $directory);
            }

            return false;
        }

        return true;
    }

    /**
     * Check writability by creating a temporary file.
     */
    protected function isDirectoryWritable(string $directory): bool
    {
        if (!is_dir($directory)) {
            return false;
        }

        $testFile = $directory . '/.write_test_' . uniqid('', true);
        $written = @file_put_contents($testFile, 'test');

        if ($written === false) {
            return false;
        }

        @unlink($testFile);

        return true;
    }
    
    /**
     * Clean up old export files (called by scheduled task)
     *
     * @param int $daysOld
     */
    public function cleanupOldExports(int $daysOld = self::KEEP_DAYS): void
    {
        // every place an export can be: the private roots getPrivateExportRoot()
        // chooses from, and the public folder earlier versions copied it to
        foreach ($this->exportDirectories() as $directory) {
            $this->cleanupDirectory($directory, $daysOld);
        }
    }
    
    /**
     * Clean up files in a directory older than specified days
     *
     * @param string $directory
     * @param int $daysOld
     */
    protected function cleanupDirectory(string $directory, int $daysOld): void
    {
        if (!file_exists($directory)) {
            return;
        }
        
        $files = glob($directory . '/*');
        $now = time();
        
        foreach ($files as $file) {
            if (is_file($file)) {
                // a file another account owns must not stop the rest being removed
                if ($now - filemtime($file) >= 60 * 60 * 24 * $daysOld && !@unlink($file)) {
                    Log::warning('Unable to remove an old export', ['file' => $file, 'error' => error_get_last()['message'] ?? null]);
                }
            }
        }
    }
}
