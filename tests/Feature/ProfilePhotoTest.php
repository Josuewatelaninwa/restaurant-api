<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Chemin d'une photo déjà enregistrée avant chaque remplacement.
     */
    private const PREVIOUS_PHOTO = 'users/ancienne.jpg';

    /**
     * Prépare un disque public factice pour ne jamais écrire dans storage/app/public.
     */
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
    }

    /**
     * Retourne les fichiers refusés parce qu'ils ne sont ni JPG, ni PNG, ni WEBP.
     *
     * @return array<string, array{\Closure(): UploadedFile}>
     */
    public static function unsupportedFiles(): array
    {
        return [
            'document PDF' => [fn (): UploadedFile => UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf')],
            'image GIF' => [fn (): UploadedFile => UploadedFile::fake()->image('animation.gif', 50, 50)],
        ];
    }

    /**
     * Retourne les rôles qui ne peuvent pas modifier la photo d'un autre compte.
     *
     * @return array<string, array{string}>
     */
    public static function nonAdministratorRoles(): array
    {
        return [
            'serveur' => ['serveur'],
            'cuisinier' => ['cuisinier'],
            'caissier' => ['caissier'],
        ];
    }

    /**
     * Enregistre sa propre photo, réduite à 256 px de côté en gardant ses proportions.
     */
    public function test_user_can_upload_their_own_photo_resized_to_256_pixels(): void
    {
        $user = User::factory()->create(['role' => 'serveur']);

        $response = $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', [
                'photo' => UploadedFile::fake()->image('portrait.jpg', 1024, 768),
            ]);

        $photoPath = $user->refresh()->photo;

        $response->assertOk()->assertExactJson([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => 'serveur',
                'actif' => true,
                'photo_url' => asset('storage/'.$photoPath),
            ],
        ]);
        $this->assertStringStartsWith('users/', $photoPath);
        $this->assertStringEndsWith('.jpg', $photoPath);
        Storage::disk('public')->assertExists($photoPath);
        $this->assertStoredImage($photoPath, 256, 192, 'image/jpeg');
    }

    /**
     * Garde le format PNG et n'agrandit jamais une photo déjà plus petite que 256 px.
     */
    public function test_small_png_photo_keeps_its_format_and_is_not_enlarged(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('avatar.png', 120, 80)])
            ->assertOk();

        $photoPath = $user->refresh()->photo;

        $this->assertStringEndsWith('.png', $photoPath);
        $this->assertStoredImage($photoPath, 120, 80, 'image/png');
    }

    /**
     * Accepte une photo WEBP et la garde au format WEBP.
     */
    public function test_webp_photo_is_accepted_and_kept_as_webp(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('avatar.webp', 300, 600)])
            ->assertOk();

        $photoPath = $user->refresh()->photo;

        $this->assertStringEndsWith('.webp', $photoPath);
        $this->assertStoredImage($photoPath, 128, 256, 'image/webp');
    }

    /**
     * Redresse une photo de téléphone d'après son orientation EXIF avant de l'enregistrer.
     */
    public function test_jpeg_photo_is_rotated_according_to_its_exif_orientation(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('L’extension exif est nécessaire pour lire l’orientation des photos.');
        }

        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', ['photo' => $this->jpegWithExifOrientation(40, 20, 6)])
            ->assertOk();

        $this->assertStoredImage($user->refresh()->photo, 20, 40, 'image/jpeg');
    }

    /**
     * Supprime l'ancien fichier quand l'utilisateur remplace sa photo.
     */
    public function test_replacing_own_photo_deletes_the_previous_file(): void
    {
        $user = $this->userWithPreviousPhoto('serveur');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('nouvelle.jpg', 400, 400)])
            ->assertOk();

        $newPhotoPath = $user->refresh()->photo;

        $this->assertNotSame(self::PREVIOUS_PHOTO, $newPhotoPath);
        Storage::disk('public')->assertMissing(self::PREVIOUS_PHOTO);
        Storage::disk('public')->assertExists($newPhotoPath);
    }

    /**
     * Supprime sa propre photo : le fichier disparaît et photo_url revient à null.
     */
    public function test_user_can_delete_their_own_photo(): void
    {
        $user = $this->userWithPreviousPhoto('cuisinier');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/me/photo')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.photo_url', null);

        Storage::disk('public')->assertMissing(self::PREVIOUS_PHOTO);
        $this->assertNull($user->refresh()->photo);
    }

    /**
     * Répond 200 avec photo_url à null quand le compte n'avait pas de photo à supprimer.
     */
    public function test_deleting_a_missing_photo_returns_200_with_a_null_photo_url(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/me/photo')
            ->assertOk()
            ->assertJsonPath('data.photo_url', null);
    }

    /**
     * Permet à l'administrateur de remplacer la photo d'un autre compte et supprime l'ancien fichier.
     */
    public function test_admin_can_replace_the_photo_of_another_account(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $waiter = $this->userWithPreviousPhoto('serveur');

        $response = $this->withToken($administrator->createToken('mobile')->plainTextToken)
            ->post('/api/v1/users/'.$waiter->id.'/photo', [
                'photo' => UploadedFile::fake()->image('serveur.png', 512, 512),
            ]);

        $newPhotoPath = $waiter->refresh()->photo;

        $response->assertOk()
            ->assertJsonPath('data.id', $waiter->id)
            ->assertJsonPath('data.photo_url', asset('storage/'.$newPhotoPath));
        Storage::disk('public')->assertMissing(self::PREVIOUS_PHOTO);
        $this->assertStoredImage($newPhotoPath, 256, 256, 'image/png');
        $this->assertNull($administrator->refresh()->photo);
    }

    /**
     * Permet à l'administrateur de supprimer la photo d'un autre compte.
     */
    public function test_admin_can_delete_the_photo_of_another_account(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $cashier = $this->userWithPreviousPhoto('caissier');

        $this->withToken($administrator->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/users/'.$cashier->id.'/photo')
            ->assertOk()
            ->assertJsonPath('data.id', $cashier->id)
            ->assertJsonPath('data.photo_url', null);

        Storage::disk('public')->assertMissing(self::PREVIOUS_PHOTO);
        $this->assertNull($cashier->refresh()->photo);
    }

    /**
     * Refuse avec 403 qu'un compte non administrateur envoie la photo d'un autre compte.
     */
    #[DataProvider('nonAdministratorRoles')]
    public function test_non_admin_cannot_upload_the_photo_of_another_account(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $colleague = $this->userWithPreviousPhoto('serveur');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/users/'.$colleague->id.'/photo', [
                'photo' => UploadedFile::fake()->image('intrus.jpg', 100, 100),
            ])
            ->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');

        $this->assertSame(self::PREVIOUS_PHOTO, $colleague->refresh()->photo);
        $this->assertSame([self::PREVIOUS_PHOTO], Storage::disk('public')->allFiles());
    }

    /**
     * Refuse avec 403 qu'un serveur supprime la photo d'un autre compte.
     */
    public function test_waiter_cannot_delete_the_photo_of_another_account(): void
    {
        $waiter = User::factory()->create(['role' => 'serveur']);
        $colleague = $this->userWithPreviousPhoto('cuisinier');

        $this->withToken($waiter->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/users/'.$colleague->id.'/photo')
            ->assertForbidden()
            ->assertJsonPath('message', 'Accès interdit.');

        $this->assertSame(self::PREVIOUS_PHOTO, $colleague->refresh()->photo);
        Storage::disk('public')->assertExists(self::PREVIOUS_PHOTO);
    }

    /**
     * Refuse l'envoi d'une photo sans token.
     */
    public function test_photo_upload_returns_401_without_a_token(): void
    {
        $this->post('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('photo.jpg', 100, 100)])
            ->assertUnauthorized();
    }

    /**
     * Refuse avec 422 un fichier qui n'est pas au format JPG, PNG ou WEBP.
     *
     * @param  \Closure(): UploadedFile  $makeFile
     */
    #[DataProvider('unsupportedFiles')]
    public function test_unsupported_file_format_returns_422(\Closure $makeFile): void
    {
        $user = $this->userWithPreviousPhoto('serveur');

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', ['photo' => $makeFile()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'photo' => 'La photo doit être au format JPG, JPEG, PNG ou WEBP.',
            ]);

        $this->assertSame(self::PREVIOUS_PHOTO, $user->refresh()->photo);
        $this->assertSame([self::PREVIOUS_PHOTO], Storage::disk('public')->allFiles());
    }

    /**
     * Refuse avec 422 une photo de plus de 2 Mo.
     */
    public function test_photo_heavier_than_2_megabytes_returns_422(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', [
                'photo' => UploadedFile::fake()->image('lourde.jpg', 100, 100)->size(2049),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo' => 'La photo ne peut pas dépasser 2048 Ko.']);

        $this->assertNull($user->refresh()->photo);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /**
     * Refuse avec 422 un fichier qui se présente comme un JPG mais ne contient pas d'image lisible.
     */
    public function test_unreadable_image_returns_422(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', [
                'photo' => UploadedFile::fake()->createWithContent('photo.jpg', 'ceci n’est pas une image'),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo' => 'La photo est illisible ou endommagée.']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /**
     * Refuse avec 422 une image de plus de 6000 px de côté, trop coûteuse à décoder.
     */
    public function test_photo_wider_than_6000_pixels_returns_422(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->post('/api/v1/me/photo', ['photo' => UploadedFile::fake()->image('panorama.png', 6001, 10)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo' => 'La photo ne peut pas dépasser 6000 pixels de côté.']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /**
     * Refuse avec 422 une requête sans fichier.
     */
    public function test_missing_photo_returns_422(): void
    {
        $user = User::factory()->create();

        $this->withToken($user->createToken('mobile')->plainTextToken)
            ->postJson('/api/v1/me/photo')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photo' => 'La photo est obligatoire.']);
    }

    /**
     * Expose photo_url à la connexion, sur /me et dans la liste des comptes.
     */
    public function test_photo_url_is_returned_by_login_me_and_the_user_list(): void
    {
        $administrator = User::factory()->create(['role' => 'admin', 'photo' => 'users/admin.jpg']);
        $waiter = User::factory()->create(['role' => 'serveur']);

        $this->postJson('/api/v1/login', ['email' => $administrator->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.photo_url', asset('storage/users/admin.jpg'));

        $this->withToken($waiter->createToken('mobile')->plainTextToken)
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.photo_url', null);

        Auth::forgetGuards();

        $users = $this->withToken($administrator->createToken('mobile')->plainTextToken)
            ->getJson('/api/v1/users')
            ->assertOk()
            ->json('data');

        $this->assertEquals(
            [$administrator->id => asset('storage/users/admin.jpg'), $waiter->id => null],
            collect($users)->pluck('photo_url', 'id')->all(),
        );
    }

    /**
     * Supprime le fichier de la photo quand l'administrateur supprime le compte.
     */
    public function test_deleting_an_account_also_deletes_its_photo_file(): void
    {
        $administrator = User::factory()->create(['role' => 'admin']);
        $waiter = $this->userWithPreviousPhoto('serveur');

        $this->withToken($administrator->createToken('mobile')->plainTextToken)
            ->deleteJson('/api/v1/users/'.$waiter->id)
            ->assertOk();

        $this->assertModelMissing($waiter);
        Storage::disk('public')->assertMissing(self::PREVIOUS_PHOTO);
    }

    /**
     * Crée un compte qui possède déjà une photo enregistrée sur le disque public.
     */
    private function userWithPreviousPhoto(string $role): User
    {
        Storage::disk('public')->put(self::PREVIOUS_PHOTO, 'ancienne photo');

        return User::factory()->create(['role' => $role, 'photo' => self::PREVIOUS_PHOTO]);
    }

    /**
     * Vérifie la taille et le format réels de l'image enregistrée sur le disque public.
     */
    private function assertStoredImage(string $path, int $width, int $height, string $mimeType): void
    {
        $imageInfo = getimagesizefromstring((string) Storage::disk('public')->get($path));

        $this->assertNotFalse($imageInfo, 'Le fichier enregistré n’est pas une image lisible.');
        $this->assertSame([$width, $height], [$imageInfo[0], $imageInfo[1]]);
        $this->assertSame($mimeType, $imageInfo['mime']);
    }

    /**
     * Crée un JPEG dont l'en-tête EXIF indique l'orientation donnée, comme une photo de téléphone.
     */
    private function jpegWithExifOrientation(int $width, int $height, int $orientation): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);

        if ($image === false) {
            throw new LogicException('Impossible de créer l’image de test.');
        }

        ob_start();
        imagejpeg($image);
        $jpeg = (string) ob_get_clean();

        $tiff = 'II'.pack('v', 42).pack('V', 8)
            .pack('v', 1).pack('vvVvv', 0x0112, 3, 1, $orientation, 0)
            .pack('V', 0);
        $exif = "Exif\0\0".$tiff;
        $app1Segment = "\xFF\xE1".pack('n', strlen($exif) + 2).$exif;

        return UploadedFile::fake()->createWithContent('telephone.jpg', substr($jpeg, 0, 2).$app1Segment.substr($jpeg, 2));
    }
}
