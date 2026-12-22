<?php

namespace Tests\Feature\UploadedFiles;

use App\Models\User;
use HafizRuslan\Finance\Models\MoneyAccount;
use HafizRuslan\Finance\Models\MoneyTransaction;
use HafizRuslan\KpopCollection\Models\KpopEra;
use HafizRuslan\UploadedFiles\Models\UploadedFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile as HttpUploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadedFileTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_create_uploaded_file()
    {
        // Use a dummy model to attach to
        $era = new KpopEra();
        $era->name = 'Test Era';
        $era->project_id = 1;
        $era->save();

        $file = new UploadedFile();
        $file->model_type = get_class($era);
        $file->model_id = $era->id;
        $file->filename = 'test.jpg';
        $file->safe_filename = 'test_safe.jpg';
        $file->original_filename = 'original_test.jpg';
        $file->type = 'image';
        $file->path = 'uploads/test.jpg';
        $file->size = '1024';
        $file->extension = 'jpg';
        $file->save();

        $this->assertDatabaseHas('uploaded_files', [
            'filename'   => 'test.jpg',
            'model_id'   => $era->id,
            'model_type' => get_class($era),
        ]);
    }

    public function test_uploaded_file_model_relationship()
    {
        $era = new KpopEra();
        $era->name = 'Test Era';
        $era->project_id = 1;
        $era->save();

        $file = new UploadedFile();
        $file->model_type = get_class($era);
        $file->model_id = $era->id;
        $file->filename = 'test.jpg';
        $file->safe_filename = 'test_safe.jpg';
        $file->original_filename = 'original_test.jpg';
        $file->type = 'image';
        $file->path = 'uploads/test.jpg';
        $file->size = '1024';
        $file->extension = 'jpg';
        $file->save();

        $this->assertEquals(get_class($era), $file->model_type);
        $this->assertEquals($era->id, $file->model_id);
    }

    public function test_images_are_resized_and_compressed_on_store()
    {
        Storage::fake('public');

        $era = new KpopEra();
        $era->name = 'Test Era';
        $era->project_id = 1;
        $era->save();

        UploadedFile::store($era, 'photo', HttpUploadedFile::fake()->image('card.jpg', 1200, 800), [300, 300], 60);

        $upload = UploadedFile::firstOrFail();
        Storage::disk('public')->assertExists($upload->path);

        [$width, $height, $type] = getimagesizefromstring(Storage::disk('public')->get($upload->path));
        $this->assertSame([300, 300, IMAGETYPE_JPEG], [$width, $height, $type]);
        $this->assertSame('card.jpg', $upload->original_filename);
    }

    public function test_png_uploads_stay_png_without_a_resize_target()
    {
        Storage::fake('public');

        $era = new KpopEra();
        $era->name = 'Test Era';
        $era->project_id = 1;
        $era->save();

        UploadedFile::store($era, 'photo', HttpUploadedFile::fake()->image('logo.png', 64, 32));

        $stored = Storage::disk('public')->get(UploadedFile::firstOrFail()->path);
        $this->assertSame([64, 32, IMAGETYPE_PNG], array_slice(getimagesizefromstring($stored), 0, 3));
    }

    public function test_rows_stored_with_legacy_class_names_still_resolve()
    {
        $user = User::factory()->create();
        $account = MoneyAccount::create(['name' => 'Maybank', 'user_id' => $user->id]);
        $transaction = new MoneyTransaction();
        $transaction->forceFill(['user_id' => $user->id, 'money_account_id' => $account->id, 'amount' => 1, 'transaction_date' => now()])->save();

        $file = new UploadedFile();
        $file->model_type = 'HafizRuslan\\Finance\\app\\Models\\MoneyTransaction';
        $file->model_id = $transaction->id;
        $file->filename = 'a.jpg';
        $file->safe_filename = 'a.jpg';
        $file->original_filename = 'a.jpg';
        $file->type = 'transaction_images';
        $file->path = 'uploads/a.jpg';
        $file->size = '1';
        $file->extension = 'jpg';
        $file->save();

        $this->assertCount(1, $transaction->transactionImages);
    }
}
