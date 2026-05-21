<?php
namespace Floynk\Core\Api;

use WP_REST_Request;
use WP_REST_Response;

/**
 * WP REST endpoints that proxy to the Django plugin API for repricer operations.
 *
 * @package    Floynk
 * @subpackage Floynk/Core/Api
 * @since      1.3.0
 */
class RepricerController extends BaseController {

    /**
     * Resource name for URL building.
     *
     * @var string
     */
    protected $resource_name = 'repricers';

    /**
     * Register REST routes under floynk/v1/repricers.
     */
    public function register_routes() {
        $namespace = $this->namespace;

        register_rest_route($namespace, '/repricers', [
            [
                'methods'  => 'GET',
                'callback' => [$this, 'list_repricers'],
                'permission_callback' => [$this, 'check_admin_permissions'],
            ],
        ]);

        register_rest_route($namespace, '/repricers/bulk-update', [
            [
                'methods'  => 'POST',
                'callback' => [$this, 'bulk_update'],
                'permission_callback' => [$this, 'check_admin_permissions'],
            ],
        ]);

        register_rest_route($namespace, '/repricers/(?P<id>\d+)', [
            [
                'methods'  => 'GET',
                'callback' => [$this, 'get_repricer'],
                'permission_callback' => [$this, 'check_admin_permissions'],
            ],
            [
                'methods'  => 'PATCH',
                'callback' => [$this, 'update_repricer'],
                'permission_callback' => [$this, 'check_admin_permissions'],
            ],
        ]);

        register_rest_route($namespace, '/repricers/(?P<id>\d+)/activate', [
            [
                'methods'  => 'POST',
                'callback' => [$this, 'toggle_activate'],
                'permission_callback' => [$this, 'check_admin_permissions'],
            ],
        ]);

        register_rest_route($namespace, '/repricers/(?P<id>\d+)/hunt', [
            [
                'methods'  => 'POST',
                'callback' => [$this, 'hunt'],
                'permission_callback' => [$this, 'check_admin_permissions'],
            ],
        ]);

        register_rest_route($namespace, '/repricers/(?P<id>\d+)/restore', [
            [
                'methods'  => 'POST',
                'callback' => [$this, 'restore'],
                'permission_callback' => [$this, 'check_admin_permissions'],
            ],
        ]);
    }

    /**
     * Convert an ApiClient result into a WP_REST_Response.
     *
     * @param array $result      ApiClient result array.
     * @param int   $success_code HTTP status for success (default 200).
     * @param string $fallback_msg Error message when API provides none.
     * @return WP_REST_Response
     */
    private function proxy_response(array $result, int $success_code = 200, string $fallback_msg = 'Request failed'): WP_REST_Response {
        if (!$result['success']) {
            return new WP_REST_Response(
                ['message' => $result['error_message'] ?? $fallback_msg],
                $result['status_code'] ?? 500
            );
        }

        return $this->format_response($result['data'], $success_code);
    }

    /**
     * GET /floynk/v1/repricers
     */
    public function list_repricers(WP_REST_Request $request): WP_REST_Response {
        $params = $request->get_query_params();
        $api = floynk_get_api_client();
        return $this->proxy_response($api->get_repricers($params));
    }

    /**
     * GET /floynk/v1/repricers/<id>
     */
    public function get_repricer(WP_REST_Request $request): WP_REST_Response {
        $id = (int) $request->get_param('id');
        $api = floynk_get_api_client();
        return $this->proxy_response($api->get_repricer($id), 200, 'Repricer not found');
    }

    /**
     * PATCH /floynk/v1/repricers/<id>
     */
    public function update_repricer(WP_REST_Request $request): WP_REST_Response {
        $id = (int) $request->get_param('id');
        $data = $request->get_json_params();
        $api = floynk_get_api_client();
        $result = $api->update_repricer($id, $data);
        if ($result['success']) {
            \Floynk\Core\Admin\WooCommerceUI::invalidate_repricer_caches();
        }
        return $this->proxy_response($result);
    }

    /**
     * POST /floynk/v1/repricers/<id>/activate
     */
    public function toggle_activate(WP_REST_Request $request): WP_REST_Response {
        $id = (int) $request->get_param('id');
        $api = floynk_get_api_client();
        $result = $api->toggle_repricer($id);
        if ($result['success']) {
            \Floynk\Core\Admin\WooCommerceUI::invalidate_repricer_caches();
        }
        return $this->proxy_response($result, 202);
    }

    /**
     * POST /floynk/v1/repricers/<id>/hunt
     */
    public function hunt(WP_REST_Request $request): WP_REST_Response {
        $id = (int) $request->get_param('id');
        $api = floynk_get_api_client();
        $result = $api->hunt_repricer($id);
        if ($result['success']) {
            \Floynk\Core\Admin\WooCommerceUI::invalidate_repricer_caches();
        }
        return $this->proxy_response($result, 202);
    }

    /**
     * POST /floynk/v1/repricers/<id>/restore
     */
    public function restore(WP_REST_Request $request): WP_REST_Response {
        $id = (int) $request->get_param('id');
        $api = floynk_get_api_client();
        $result = $api->restore_repricer($id);
        if ($result['success']) {
            \Floynk\Core\Admin\WooCommerceUI::invalidate_repricer_caches();
        }
        return $this->proxy_response($result, 202);
    }

    /**
     * POST /floynk/v1/repricers/bulk-update
     */
    public function bulk_update(WP_REST_Request $request): WP_REST_Response {
        $data = $request->get_json_params();
        $updates = $data['updates'] ?? [];
        $api = floynk_get_api_client();
        $result = $api->bulk_update_repricers($updates);
        if ($result['success']) {
            \Floynk\Core\Admin\WooCommerceUI::invalidate_repricer_caches();
        }
        return $this->proxy_response($result);
    }
}
