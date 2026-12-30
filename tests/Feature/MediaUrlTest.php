<?php

namespace Tests\Feature;

use App\Models\Page;
use App\Support\MediaUrlGenerator;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\TestCase;

class MediaUrlTest extends TestCase
{
    public function test_images_in_a_bucket_without_a_public_address_get_signed_links(): void
    {
        $image = $this->imageOnBucketWithUrl(null);

        $this->assertStringContainsString('X-Amz-Signature=', $image->getUrl('thumb'));
        $this->assertMatchesRegularExpression('#/7/responsive-images/me___large_800_600\.jpg\?\S*X-Amz-Signature=\S+ 800w$#', MediaUrlGenerator::srcset($image, 'large'));
    }

    public function test_images_in_a_public_bucket_keep_their_plain_links(): void
    {
        $image = $this->imageOnBucketWithUrl('https://images.example.com');

        $this->assertSame('https://images.example.com/7/conversions/me-thumb.jpg', $image->getUrl('thumb'));
        $this->assertStringStartsWith('https://images.example.com/7/responsive-images/', MediaUrlGenerator::srcset($image, 'large'));
        $this->assertStringNotContainsString('X-Amz-Signature=', MediaUrlGenerator::srcset($image, 'large'));
    }

    private function imageOnBucketWithUrl(?string $url): Media
    {
        // As Laravel Cloud sets up an attached bucket.
        config(['filesystems.disks.bucket' => [
            'driver' => 's3', 'key' => 'key', 'secret' => 'secret', 'region' => 'auto',
            'bucket' => 'images', 'endpoint' => 'https://account.r2.cloudflarestorage.com', 'url' => $url,
        ]]);
        Storage::forgetDisk('bucket');

        return (new Media)->forceFill([
            'id' => 7, 'model_type' => (new Page)->getMorphClass(), 'collection_name' => Page::MEDIA_COLLECTION,
            'name' => 'me', 'file_name' => 'me.jpg', 'mime_type' => 'image/jpeg',
            'disk' => 'bucket', 'conversions_disk' => 'bucket',
            'manipulations' => [], 'custom_properties' => [], 'generated_conversions' => ['thumb' => true],
            'responsive_images' => ['large' => ['urls' => ['me___large_800_600.jpg']]],
        ]);
    }
}
