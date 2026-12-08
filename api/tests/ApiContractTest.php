<?php

use App\Models\Media;
use App\Models\MediaCategory;
use App\Models\Post;
use App\Models\PostCategory;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ApiContractTest extends TestCase
{
    /**
     * Minimal valid 1x1 PNG image (base64).
     */
    const SAMPLE_PNG_BASE64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    /**
     * Files created in storage during a test to clean up in tearDown.
     *
     * @var array
     */
    protected $createdStoragePaths = [];

    /**
     * Temp files created on disk during a test to clean up in tearDown.
     *
     * @var array
     */
    protected $createdTempFiles = [];

    public function setUp()
    {
        parent::setUp();
        $this->setUpContractDatabase();
    }

    public function tearDown()
    {
        foreach ($this->createdStoragePaths as $path) {
            if (Storage::exists($path)) {
                Storage::delete($path);
            }
        }
        $this->createdStoragePaths = [];

        foreach ($this->createdTempFiles as $file) {
            if (file_exists($file)) {
                @unlink($file);
            }
        }
        $this->createdTempFiles = [];

        parent::tearDown();
    }

    protected function decodeJson($response)
    {
        $decoded = json_decode($response->getContent(), true);
        $this->assertNotNull($decoded, 'Expected valid JSON response, got: ' . $response->getContent());
        return $decoded;
    }

    protected function createSampleUploadedPng($filename = 'sample.png')
    {
        $tmpPath = sys_get_temp_dir() . '/cms_test_' . uniqid() . '_' . $filename;
        file_put_contents($tmpPath, base64_decode(self::SAMPLE_PNG_BASE64));
        $this->createdTempFiles[] = $tmpPath;

        return new UploadedFile($tmpPath, $filename, 'image/png', filesize($tmpPath), null, true);
    }

    protected function seedMediaRecord($categoryId = null)
    {
        $media = new Media;
        if ($categoryId) {
            $media->media_category_id = $categoryId;
        }
        $media->name = 'Seeded Image';
        $media->filesize = strlen(base64_decode(self::SAMPLE_PNG_BASE64));
        $media->mime = 'image/png';
        $media->key = 'seeded0123456789abcdef0123456789.png';
        $media->path = '202601/15/';
        $media->save();

        $storagePath = 'uploads/m/' . $media->path . $media->key;
        Storage::put($storagePath, base64_decode(self::SAMPLE_PNG_BASE64));
        $this->createdStoragePaths[] = $storagePath;

        return $media;
    }

    protected function seedPostCategory($name = 'News', $slug = 'news', $parent = null)
    {
        $category = new PostCategory;
        $category->active = 1;
        $category->slug = $slug;
        $category->name = $name;
        $category->description = $name . ' description';
        $category->meta_title = $name . ' meta title';
        $category->meta_description = $name . ' meta description';
        $category->save();

        $parentNode = $parent ?: PostCategory::root();
        $category->makeChildOf($parentNode);

        return PostCategory::find($category->id);
    }

    protected function seedPost($categoryId = null)
    {
        $post = new Post;
        $post->slug = 'seeded-post';
        $post->title = 'Seeded Post';
        $post->content = '<p>Seeded body</p>';
        $post->status = 'published';
        $post->visibility = 'public';
        $post->published_at = self::FIXED_NOW;
        $post->save();

        if ($categoryId) {
            $post->categories()->sync([$categoryId]);
        }
        $post->retag(['news', 'laravel']);

        return $post;
    }

    protected function buildHs256Jwt(array $claims, $secret)
    {
        $base64Url = function ($data) {
            return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        };

        $header = $base64Url(json_encode(['typ' => 'JWT', 'alg' => 'HS256']));
        $payload = $base64Url(json_encode($claims));
        $signature = $base64Url(hash_hmac('sha256', $header . '.' . $payload, $secret, true));

        return $header . '.' . $payload . '.' . $signature;
    }

    // =========================================================================
    // Helper & Auth Routes
    // =========================================================================

    /** Route: POST /api/admin/slug */
    public function testPostAdminSlug()
    {
        $response = $this->call('POST', '/api/admin/slug', ['slug' => 'Hello Laravel CMS!']);
        $this->assertMatchesSnapshot('post_admin_slug', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/auth/login */
    public function testPostAdminAuthLogin()
    {
        $response = $this->call('POST', '/api/admin/auth/login', [
            'email'    => 'admin@emcoo.com',
            'password' => 'adminmark',
        ]);

        $body = $this->decodeJson($response);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertArrayHasKey('token', $body['result']);
        $this->assertRegExp('/^[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+$/', $body['result']['token']);

        $this->assertMatchesSnapshot('post_admin_auth_login', $response->getStatusCode(), $body, function ($data) {
            $data['result']['token'] = '<JWT_TOKEN>';
            return $data;
        });
    }

    /** Route: POST /api/admin/auth/logout */
    public function testPostAdminAuthLogout()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/auth/logout', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('post_admin_auth_logout', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/auth/refresh-token */
    public function testPostAdminAuthRefreshToken()
    {
        $token = $this->issueAdminToken(1);
        \Carbon\Carbon::setTestNow(\Carbon\Carbon::now()->addSeconds(5));
        $response = $this->call('POST', '/api/admin/auth/refresh-token', [], [], [], $this->authServer($token));

        $body = $this->decodeJson($response);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertArrayHasKey('token', $body['result']);
        $this->assertNotEquals($token, $body['result']['token']);
        $this->assertRegExp('/^[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+\.[A-Za-z0-9\-_]+$/', $body['result']['token']);

        $this->assertMatchesSnapshot('post_admin_auth_refresh_token', $response->getStatusCode(), $body, function ($data) {
            $data['result']['token'] = '<JWT_TOKEN>';
            return $data;
        });
    }

    /** Route: GET /api/admin/me */
    public function testGetAdminMe()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/me', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_me', $response->getStatusCode(), $this->decodeJson($response));
    }

    // =========================================================================
    // Media Categories CRUD
    // =========================================================================

    /** Route: GET /api/admin/media/categories */
    public function testGetAdminMediaCategories()
    {
        $cat = new MediaCategory;
        $cat->name = 'Banners';
        $cat->save();

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/media/categories', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_media_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/admin/media/categories/{id} */
    public function testGetAdminMediaCategoriesShow()
    {
        $cat = new MediaCategory;
        $cat->name = 'Banners';
        $cat->save();

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/media/categories/' . $cat->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_media_categories_show', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/media/categories */
    public function testPostAdminMediaCategories()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/media/categories', [
            'name' => 'Gallery',
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('post_admin_media_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: PUT /api/admin/media/categories/{id} */
    public function testPutAdminMediaCategories()
    {
        $cat = new MediaCategory;
        $cat->name = 'Old Name';
        $cat->save();

        $token = $this->issueAdminToken(1);
        $response = $this->call('PUT', '/api/admin/media/categories/' . $cat->id, [
            'name' => 'Updated Gallery',
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('put_admin_media_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: DELETE /api/admin/media/categories/{id} */
    public function testDeleteAdminMediaCategories()
    {
        $cat = new MediaCategory;
        $cat->name = 'Disposable';
        $cat->save();

        $token = $this->issueAdminToken(1);
        $response = $this->call('DELETE', '/api/admin/media/categories/' . $cat->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('delete_admin_media_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    // =========================================================================
    // Media CRUD + Public Serve
    // =========================================================================

    /** Route: GET /api/admin/media */
    public function testGetAdminMedia()
    {
        $cat = new MediaCategory;
        $cat->name = 'Uploads';
        $cat->save();
        $this->seedMediaRecord($cat->id);

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/media', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_media', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/admin/media/{id} */
    public function testGetAdminMediaShow()
    {
        $cat = new MediaCategory;
        $cat->name = 'Uploads';
        $cat->save();
        $media = $this->seedMediaRecord($cat->id);

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/media/' . $media->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_media_show', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/media */
    public function testPostAdminMedia()
    {
        $cat = new MediaCategory;
        $cat->name = 'Uploads';
        $cat->save();

        $token = $this->issueAdminToken(1);
        $file = $this->createSampleUploadedPng('contract.png');
        $response = $this->call('POST', '/api/admin/media', [
            'name'              => 'Contract Upload',
            'media_category_id' => $cat->id,
        ], [], ['attachment' => $file], $this->authServer($token));

        $body = $this->decodeJson($response);
        $this->assertEquals(200, $response->getStatusCode());

        if (isset($body['result']['path']) && isset($body['result']['key'])) {
            $this->createdStoragePaths[] = 'uploads/m/' . $body['result']['path'] . $body['result']['key'];
        }

        $this->assertRegExp('/^[a-f0-9]{32}\.png$/', $body['result']['key']);
        $this->assertRegExp('/^\d{6}\/\d{2}\/$/', $body['result']['path']);

        $this->assertMatchesSnapshot('post_admin_media', $response->getStatusCode(), $body, function ($data) {
            $data['result']['path'] = '<DATE_PATH>';
            $data['result']['key'] = '<MEDIA_KEY>.png';
            $data['result']['url'] = 'http://localhost/api/media/m/<DATE_PATH><MEDIA_KEY>.png';
            return $data;
        });
    }

    /** Route: PUT /api/admin/media/{id} */
    public function testPutAdminMedia()
    {
        $cat = new MediaCategory;
        $cat->name = 'Uploads';
        $cat->save();
        $media = $this->seedMediaRecord($cat->id);

        $token = $this->issueAdminToken(1);
        $response = $this->call('PUT', '/api/admin/media/' . $media->id, [
            'name'              => 'Renamed Media',
            'media_category_id' => $cat->id,
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('put_admin_media', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: DELETE /api/admin/media/{id} */
    public function testDeleteAdminMedia()
    {
        $media = $this->seedMediaRecord();

        $token = $this->issueAdminToken(1);
        $response = $this->call('DELETE', '/api/admin/media/' . $media->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('delete_admin_media', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/media/{type}/{yearAndMonth}/{day}/{filename} */
    public function testGetPublicMediaFile()
    {
        $media = $this->seedMediaRecord();

        $response = $this->call('GET', '/api/media/m/202601/15/' . $media->key);
        $this->assertEquals(200, $response->getStatusCode());
        $this->assertEquals('image/png', $response->headers->get('Content-Type'));
        $this->assertSame(base64_decode(self::SAMPLE_PNG_BASE64), $response->getContent());

        $this->assertMatchesSnapshot('get_public_media_file', $response->getStatusCode(), [
            'content_type'   => $response->headers->get('Content-Type'),
            'content_length' => strlen($response->getContent()),
            'content_sha256' => hash('sha256', $response->getContent()),
        ]);
    }

    // =========================================================================
    // Post Categories CRUD + Move
    // =========================================================================

    /** Route: GET /api/admin/posts/categories */
    public function testGetAdminPostsCategories()
    {
        $this->seedPostCategory('News', 'news');

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/posts/categories', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_posts_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/admin/posts/categories/{id} */
    public function testGetAdminPostsCategoriesShow()
    {
        $cat = $this->seedPostCategory('News', 'news');

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/posts/categories/' . $cat->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_posts_categories_show', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/posts/categories */
    public function testPostAdminPostsCategories()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/posts/categories', [
            'name'             => 'Announcements',
            'slug'             => 'announcements',
            'active'           => 1,
            'description'      => 'Company announcements',
            'meta_title'       => 'Announcements Meta',
            'meta_description' => 'Announcements Meta Desc',
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('post_admin_posts_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: PUT /api/admin/posts/categories/{id} */
    public function testPutAdminPostsCategories()
    {
        $cat = $this->seedPostCategory('News', 'news');

        $token = $this->issueAdminToken(1);
        $response = $this->call('PUT', '/api/admin/posts/categories/' . $cat->id, [
            'name'             => 'Updated News',
            'slug'             => 'updated-news',
            'active'           => 1,
            'description'      => 'Updated description',
            'meta_title'       => 'Updated Meta',
            'meta_description' => 'Updated Meta Desc',
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('put_admin_posts_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: DELETE /api/admin/posts/categories/{id} */
    public function testDeleteAdminPostsCategories()
    {
        $cat = $this->seedPostCategory('Temp Category', 'temp-category');

        $token = $this->issueAdminToken(1);
        $response = $this->call('DELETE', '/api/admin/posts/categories/' . $cat->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('delete_admin_posts_categories', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/posts/categories/{id}/move */
    public function testPostAdminPostsCategoriesMove()
    {
        $parent = $this->seedPostCategory('Parent', 'parent');
        $child = $this->seedPostCategory('Child', 'child');

        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/posts/categories/' . $child->id . '/move', [
            'parent_id' => $parent->id,
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('post_admin_posts_categories_move', $response->getStatusCode(), $this->decodeJson($response));
        $this->assertEquals($parent->id, PostCategory::find($child->id)->parent_id);
    }

    // =========================================================================
    // Posts CRUD
    // =========================================================================

    /** Route: GET /api/admin/posts */
    public function testGetAdminPosts()
    {
        $cat = $this->seedPostCategory('News', 'news');
        $this->seedPost($cat->id);

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/posts', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_posts', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/admin/posts/{id} */
    public function testGetAdminPostsShow()
    {
        $cat = $this->seedPostCategory('News', 'news');
        $post = $this->seedPost($cat->id);

        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/posts/' . $post->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_posts_show', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/posts */
    public function testPostAdminPosts()
    {
        $cat = $this->seedPostCategory('News', 'news');

        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/posts', [
            'title'        => 'New Contract Post',
            'slug'         => 'new-contract-post',
            'content'      => '<p>Hello world</p>',
            'status'       => 'published',
            'visibility'   => 'public',
            'published_at' => self::FIXED_NOW,
            'categories'   => [$cat->id],
            'tags'         => ['cms', 'contract'],
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('post_admin_posts', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: PUT /api/admin/posts/{id} */
    public function testPutAdminPosts()
    {
        $cat = $this->seedPostCategory('News', 'news');
        $post = $this->seedPost($cat->id);

        $token = $this->issueAdminToken(1);
        $response = $this->call('PUT', '/api/admin/posts/' . $post->id, [
            'title'        => 'Updated Contract Post',
            'slug'         => 'updated-contract-post',
            'content'      => '<p>Updated body</p>',
            'status'       => 'draft',
            'visibility'   => 'private',
            'published_at' => self::FIXED_NOW,
            'categories'   => [$cat->id],
            'tags'         => ['updated'],
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('put_admin_posts', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: DELETE /api/admin/posts/{id} */
    public function testDeleteAdminPosts()
    {
        $cat = $this->seedPostCategory('News', 'news');
        $post = $this->seedPost($cat->id);

        $token = $this->issueAdminToken(1);
        $response = $this->call('DELETE', '/api/admin/posts/' . $post->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('delete_admin_posts', $response->getStatusCode(), $this->decodeJson($response));
    }

    // =========================================================================
    // Users CRUD
    // =========================================================================

    /** Route: GET /api/admin/users */
    public function testGetAdminUsers()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/users', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_users', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/admin/users/{id} */
    public function testGetAdminUsersShow()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/users/1', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_users_show', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/users */
    public function testPostAdminUsers()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/users', [
            'firstname' => 'Priya',
            'lastname'  => 'Reviewer',
            'email'     => 'priya@example.com',
            'password'  => 'secret1234',
            'active'    => 1,
            'roles'     => [1],
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('post_admin_users', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: PUT /api/admin/users/{id} */
    public function testPutAdminUsers()
    {
        $user = User::create([
            'firstname' => 'Marcus',
            'lastname'  => 'Frontend',
            'email'     => 'marcus@example.com',
            'password'  => 'secret1234',
            'active'    => 1,
        ]);

        $token = $this->issueAdminToken(1);
        $response = $this->call('PUT', '/api/admin/users/' . $user->id, [
            'firstname' => 'MarcusUpdated',
            'lastname'  => 'Reviewer',
            'email'     => 'marcus.updated@example.com',
            'active'    => 1,
            'roles'     => [1],
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('put_admin_users', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: DELETE /api/admin/users/{id} */
    public function testDeleteAdminUsers()
    {
        $user = User::create([
            'firstname' => 'Temp',
            'lastname'  => 'User',
            'email'     => 'temp@example.com',
            'password'  => 'secret1234',
            'active'    => 1,
        ]);

        $token = $this->issueAdminToken(1);
        $response = $this->call('DELETE', '/api/admin/users/' . $user->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('delete_admin_users', $response->getStatusCode(), $this->decodeJson($response));
    }

    // =========================================================================
    // Roles CRUD
    // =========================================================================

    /** Route: GET /api/admin/roles */
    public function testGetAdminRoles()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/roles', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_roles', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/admin/roles/{id} */
    public function testGetAdminRolesShow()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/roles/1', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_roles_show', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: POST /api/admin/roles */
    public function testPostAdminRoles()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/roles', [
            'name'         => 'editor',
            'display_name' => 'Editor',
            'description'  => 'Content editor role',
            'permissions'  => [1, 10, 11],
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('post_admin_roles', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: PUT /api/admin/roles/{id} */
    public function testPutAdminRoles()
    {
        $role = new Role;
        $role->name = 'editor';
        $role->display_name = 'Editor';
        $role->description = 'Initial description';
        $role->save();

        $token = $this->issueAdminToken(1);
        $response = $this->call('PUT', '/api/admin/roles/' . $role->id, [
            'name'         => 'senior-editor',
            'display_name' => 'Senior Editor',
            'description'  => 'Updated editor role',
            'permissions'  => [1, 10],
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('put_admin_roles', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: DELETE /api/admin/roles/{id} */
    public function testDeleteAdminRoles()
    {
        $role = new Role;
        $role->name = 'disposable';
        $role->display_name = 'Disposable';
        $role->description = 'To be deleted';
        $role->save();

        $token = $this->issueAdminToken(1);
        $response = $this->call('DELETE', '/api/admin/roles/' . $role->id, [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('delete_admin_roles', $response->getStatusCode(), $this->decodeJson($response));
    }

    // =========================================================================
    // Permissions Index + Show
    // =========================================================================

    /** Route: GET /api/admin/permissions */
    public function testGetAdminPermissions()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/permissions', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_permissions', $response->getStatusCode(), $this->decodeJson($response));
    }

    /** Route: GET /api/admin/permissions/{id} */
    public function testGetAdminPermissionsShow()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/permissions/1', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('get_admin_permissions_show', $response->getStatusCode(), $this->decodeJson($response));
    }

    // =========================================================================
    // Error Envelope Contract Tests
    // =========================================================================

    public function testErrorTokenNotProvided()
    {
        $response = $this->call('GET', '/api/admin/me');
        $this->assertMatchesSnapshot('error_token_not_provided', $response->getStatusCode(), $this->decodeJson($response));
    }

    public function testErrorTokenInvalid()
    {
        $now = \Carbon\Carbon::now()->timestamp;
        $invalidJwt = $this->buildHs256Jwt([
            'iss' => 'http://localhost/api/admin/auth/login',
            'iat' => $now,
            'exp' => $now + 3600,
            'nbf' => $now,
            'sub' => 1,
            'aud' => 'user',
            'jti' => 'invalid-signature-jti',
        ], 'wrong-secret-key-that-fails-verification');

        $response = $this->call('GET', '/api/admin/me', [], [], [], $this->authServer($invalidJwt));
        $body = $this->decodeJson($response);
        $this->assertEquals(400, $response->getStatusCode());
        $this->assertSame('token_invalid', $body['message']);
        $this->assertMatchesSnapshot('error_token_invalid', $response->getStatusCode(), $body);
    }

    public function testErrorTokenExpired()
    {
        $now = \Carbon\Carbon::now()->timestamp;
        $expiredJwt = $this->buildHs256Jwt([
            'iss' => 'http://localhost/api/admin/auth/login',
            'iat' => $now - 7200,
            'exp' => $now - 3600,
            'nbf' => $now - 7200,
            'sub' => 1,
            'aud' => 'user',
            'jti' => 'expired-contract-jti',
        ], config('jwt.secret'));

        $response = $this->call('GET', '/api/admin/me', [], [], [], $this->authServer($expiredJwt));
        $this->assertMatchesSnapshot('error_token_expired', $response->getStatusCode(), $this->decodeJson($response));
    }

    public function testErrorUserNotFoundFromToken()
    {
        $now = \Carbon\Carbon::now()->timestamp;
        $orphanJwt = $this->buildHs256Jwt([
            'iss' => 'http://localhost/api/admin/auth/login',
            'iat' => $now - 10,
            'exp' => $now + 3600,
            'nbf' => $now - 10,
            'sub' => 999999,
            'aud' => 'user',
            'jti' => 'orphan-user-jti',
        ], config('jwt.secret'));

        $response = $this->call('GET', '/api/admin/me', [], [], [], $this->authServer($orphanJwt));
        $this->assertMatchesSnapshot('error_user_not_found', $response->getStatusCode(), $this->decodeJson($response));
    }

    public function testErrorLoginWrongPassword()
    {
        $response = $this->call('POST', '/api/admin/auth/login', [
            'email'    => 'admin@emcoo.com',
            'password' => 'wrongpassword',
        ]);
        $this->assertMatchesSnapshot('error_login_wrong_password', $response->getStatusCode(), $this->decodeJson($response));
    }

    public function testErrorValidationResourceException()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('POST', '/api/admin/posts', [
            'title' => 'Missing Slug Post',
        ], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('error_validation_resource_exception', $response->getStatusCode(), $this->decodeJson($response));
    }

    public function testErrorUnauthorizedPermission()
    {
        $user = User::create([
            'firstname' => 'NoPerms',
            'lastname'  => 'User',
            'email'     => 'noperms@example.com',
            'password'  => 'secret1234',
            'active'    => 1,
        ]);

        $token = $this->issueAdminToken($user->id);
        $response = $this->call('GET', '/api/admin/posts', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('error_unauthorized_permission', $response->getStatusCode(), $this->decodeJson($response));
    }

    public function testErrorNotFoundException()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('GET', '/api/admin/posts/999999', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('error_not_found', $response->getStatusCode(), $this->decodeJson($response));
    }

    public function testErrorRestrictToChangeOwnerRole()
    {
        $token = $this->issueAdminToken(1);
        $response = $this->call('DELETE', '/api/admin/roles/1', [], [], [], $this->authServer($token));

        $this->assertMatchesSnapshot('error_restrict_owner_role', $response->getStatusCode(), $this->decodeJson($response));
    }

    // =========================================================================
    // Dedicated Legacy JWT Compatibility Contract Test
    // =========================================================================

    /**
     * Contract: A JWT minted by the Laravel 5.1 login endpoint (HS256, JWT_SECRET,
     * sub=<user_id>, aud='user') MUST authenticate against protected routes on the
     * migrated app, and tokens with a different aud MUST be rejected.
     */
    public function testLegacyJwtTokenAuthenticatesProtectedRoutes()
    {
        // Use real wall-clock time so JWT iat/exp match tymon/jwt-auth validation.
        \Carbon\Carbon::setTestNow();

        // 1. Obtain a real JWT from the current login endpoint
        $loginResponse = $this->call('POST', '/api/admin/auth/login', [
            'email'    => 'admin@emcoo.com',
            'password' => 'adminmark',
        ]);
        $this->assertEquals(200, $loginResponse->getStatusCode());
        $loginBody = $this->decodeJson($loginResponse);
        $issuedToken = $loginBody['result']['token'];

        // 2. Verify header & payload claims match the documented contract
        $parts = explode('.', $issuedToken);
        $this->assertCount(3, $parts);
        $header = json_decode(base64_decode(strtr($parts[0], '-_', '+/')), true);
        $claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/')), true);

        $this->assertSame('HS256', $header['alg']);
        $this->assertEquals(1, $claims['sub']);
        $this->assertSame('user', $claims['aud']);
        foreach (['iss', 'iat', 'exp', 'nbf', 'sub', 'jti'] as $requiredClaim) {
            $this->assertArrayHasKey($requiredClaim, $claims);
        }

        // 3. Verify signature matches config('jwt.secret')
        $expectedSig = rtrim(strtr(
            base64_encode(hash_hmac('sha256', $parts[0] . '.' . $parts[1], config('jwt.secret'), true)),
            '+/',
            '-_'
        ), '=');
        $this->assertSame($expectedSig, $parts[2]);

        // 4. Verify the issued token authenticates GET /api/admin/me
        $this->refreshApplication();
        $meResponse = $this->call('GET', '/api/admin/me', [], [], [], $this->authServer($issuedToken));
        $this->assertEquals(200, $meResponse->getStatusCode());
        $meBody = $this->decodeJson($meResponse);
        $this->assertTrue($meBody['status']);
        $this->assertSame('admin@emcoo.com', $meBody['result']['email']);

        // 5. Verify an externally-minted legacy-format token (simulating a pre-cutover
        //    token presented to the new Laravel 11 app) authenticates protected routes
        $now = time();
        $preCutoverJwt = $this->buildHs256Jwt([
            'iss' => 'http://localhost/api/admin/auth/login',
            'iat' => $now - 60,
            'exp' => $now + 3600,
            'nbf' => $now - 60,
            'sub' => 1,
            'aud' => 'user',
            'jti' => 'legacy-pre-cutover-token',
        ], config('jwt.secret'));

        $this->refreshApplication();
        $postsResponse = $this->call('GET', '/api/admin/posts', [], [], [], $this->authServer($preCutoverJwt));
        $this->assertEquals(200, $postsResponse->getStatusCode());
        $postsBody = $this->decodeJson($postsResponse);
        $this->assertTrue($postsBody['status']);

        // 6. Verify a token with wrong aud is rejected with token_invalid
        $wrongAudJwt = $this->buildHs256Jwt([
            'iss' => 'http://localhost/api/admin/auth/login',
            'iat' => $now - 60,
            'exp' => $now + 3600,
            'nbf' => $now - 60,
            'sub' => 1,
            'aud' => 'other',
            'jti' => 'wrong-aud-token',
        ], config('jwt.secret'));

        $this->refreshApplication();
        $wrongAudResponse = $this->call('GET', '/api/admin/me', [], [], [], $this->authServer($wrongAudJwt));
        $wrongAudBody = $this->decodeJson($wrongAudResponse);
        $this->assertFalse($wrongAudBody['status']);
        $this->assertSame('token_invalid', $wrongAudBody['message']);
    }
}
