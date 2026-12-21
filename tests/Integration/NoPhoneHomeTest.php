<?php
/**
 * Guidelines 7 and 9: no request leaves the site until an administrator connects it, and
 * admin notices stay on the screens they belong to.
 *
 * @package OpenQR
 */

class NoPhoneHomeTest extends OpenQR_TestCase {

	/** @var int */
	private $admin;

	public function set_up(): void {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		OpenQR_Capabilities::seed_roles();
		wp_set_current_user( $this->admin );
	}

	private function render( callable $screen ): string {
		ob_start();
		$screen();
		return (string) ob_get_clean();
	}

	public function test_no_admin_screen_contacts_openqr_before_connecting(): void {
		OpenQR_Settings::disconnect();
		OpenQR_Activator::activate();

		$settings = $this->render( array( 'OpenQR_Admin_Settings', 'render' ) );
		$this->render( array( 'OpenQR_Admin_Dashboard', 'render' ) );
		$this->render( array( 'OpenQR_Admin_Codes', 'render' ) );
		$this->render( array( 'OpenQR_Admin_Create', 'render' ) );
		$this->render( array( 'OpenQR_Admin_Analytics', 'render' ) );
		do_shortcode( '[openqr code="code-x"]' );

		$this->assertCount( 0, MockHttp::$requests );
		$this->assertStringNotContainsString( 'API status', $settings );
		$this->assertStringContainsString( 'https://openqr.uk/privacy', $settings );
		$this->assertStringContainsString( 'https://openqr.uk/terms', $settings );
	}

	public function test_settings_status_check_runs_once_connected(): void {
		MockHttp::queue_json( 200, array( 'version' => '1' ) );
		$settings = $this->render( array( 'OpenQR_Admin_Settings', 'render' ) );

		$this->assertCount( 1, MockHttp::$requests );
		$this->assertSame( 'https://openqr.uk/v1', MockHttp::$requests[0]['url'] );
		$this->assertStringContainsString( 'API status', $settings );
	}

	public function test_reconnect_banner_stays_off_unrelated_screens(): void {
		OpenQR_Settings::mark_auth_failed();

		set_current_screen( 'dashboard' );
		$this->assertSame( '', $this->render( array( 'OpenQR_Admin', 'reconnect_banner' ) ) );

		set_current_screen( 'edit-post' );
		$this->assertSame( '', $this->render( array( 'OpenQR_Admin', 'reconnect_banner' ) ) );

		set_current_screen( 'plugins' );
		$this->assertStringContainsString( 'Reconnect', $this->render( array( 'OpenQR_Admin', 'reconnect_banner' ) ) );

		set_current_screen( 'toplevel_page_openqr' );
		$this->assertStringContainsString( 'Reconnect', $this->render( array( 'OpenQR_Admin', 'reconnect_banner' ) ) );
	}

	public function test_error_text_comes_from_the_flash_never_the_url(): void {
		$_GET['openqr_error']  = 'Your account is suspended, call 0800 000';
		$_GET['openqr_result'] = 'Your account is suspended, call 0800 000';
		$codes                 = $this->render( array( 'OpenQR_Admin_Codes', 'render' ) );
		$create                = $this->render( array( 'OpenQR_Admin_Create', 'render' ) );
		unset( $_GET['openqr_error'], $_GET['openqr_result'] );
		$this->assertStringNotContainsString( 'suspended', $codes . $create );

		OpenQR_Admin::flash( 'Plan limit reached.' );
		$this->assertStringContainsString( 'Plan limit reached.', $this->render( array( 'OpenQR_Admin_Codes', 'render' ) ) );
		$this->assertStringNotContainsString( 'Plan limit reached.', $this->render( array( 'OpenQR_Admin_Codes', 'render' ) ), 'shown once' );
	}

	public function test_activity_screen_refuses_codes_the_user_cannot_manage(): void {
		$editor = self::factory()->user->create( array( 'role' => 'editor' ) );
		$this->grant( $editor, false, true );
		wp_set_current_user( $editor );

		$_GET['code'] = 'code-remote';
		$html         = $this->render( array( 'OpenQR_Admin_Analytics', 'render' ) );
		unset( $_GET['code'] );

		$this->assertStringContainsString( 'You cannot view activity for this QR code.', $html );
		$this->assertCount( 0, MockHttp::$requests );
	}
}
