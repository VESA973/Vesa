<?php

namespace App\Models;

use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

#[Fillable(['title', 'slug', 'category', 'client', 'client_logo', 'year', 'excerpt', 'challenge', 'solution', 'result', 'technologies', 'url', 'cover_image', 'screenshot', 'gallery', 'is_featured', 'is_published', 'sort_order'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory;

    /**
     * Website types shown in the portfolio, keyed by stored value.
     *
     * @var array<string, string>
     */
    public const CATEGORIES = [
        'vitrine' => 'Site vitrine',
        'ecommerce' => 'E-commerce',
        'application' => 'Application web',
    ];

    /**
     * A capture only matches the address it was taken from: drop it when the address changes.
     */
    protected static function booted(): void
    {
        static::updating(function (Project $project): void {
            if ($project->isDirty('url') && $project->screenshot) {
                Storage::disk('public')->delete($project->screenshot);
                $project->screenshot = null;
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'technologies' => 'array',
            'gallery' => 'array',
            'is_featured' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    /**
     * Use the slug in public URLs.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Only projects visible on the public site, in the admin's chosen order.
     *
     * @param  Builder<Project>  $query
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_published', true)->orderBy('sort_order')->latest('year');
    }

    /**
     * Image shown on the public site: the website capture, or the uploaded image when there is none.
     */
    public function displayImage(): ?string
    {
        return $this->screenshot ?? $this->cover_image;
    }

    /**
     * Capture the project's website and store the image locally. On failure the current image is kept.
     */
    public function captureScreenshot(): bool
    {
        // shortcut: Microlink without an API key allows about 50 captures a day, add a key if that is ever reached.
        try {
            $response = Http::connectTimeout(5)->timeout(40)->get('https://api.microlink.io/', [
                'url' => $this->url,
                'screenshot.type' => 'jpeg',
                'meta' => 'false',
                'viewport.width' => 1440,
                'viewport.height' => 900,
                'viewport.deviceScaleFactor' => 1,
                'waitForTimeout' => 3000,
                'embed' => 'screenshot.url',
            ]);
        } catch (ConnectionException) {
            return false;
        }

        if (! $response->successful() || ! str_starts_with($response->header('Content-Type'), 'image/jpeg')) {
            return false;
        }

        // A new name each time, so browsers do not keep showing the previous capture.
        $path = 'projects/captures/'.$this->id.'-'.now()->getTimestampMs().'.jpg';
        if (! Storage::disk('public')->put($path, $response->body())) {
            return false;
        }

        $previous = $this->screenshot;
        $this->update(['screenshot' => $path]);
        if ($previous) {
            Storage::disk('public')->delete($previous);
        }

        return true;
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category] ?? $this->category;
    }
}
