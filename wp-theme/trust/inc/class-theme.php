<?php
/**
 * Запуск модулей темы.
 *
 * @package Trust
 */

namespace Trust;

defined( 'ABSPATH' ) || exit;

/**
 * Подключает модули темы в нужном порядке.
 */
final class Theme {

	/**
	 * Регистрирует хуки всех модулей.
	 */
	public static function boot(): void {
		Setup::register();
		Cleanup::register();
		Assets::register();
		Dependencies::register();
		Translit::register();
		Urls::register();
		Content_Types::register();
		Content_Fields::register();
		Blog::register();
		Cases::register();
		Reviews::register();
		Reviews_List::register();
		Cases_Grid::register();
		Answers_List::register();
		Pagination::register();
		Post_Stats::register();
		Comments::register();
		Article::register();
		Rubric::register();
		Tag_Page::register();
		Author_Page::register();
		Answer_Page::register();
		Case_Page::register();
		Content::register();
		Not_Found::register();
		Team::register();
		Vacancies::register();
		Questions::register();
		Admin::register();
		Page_Types::register();
		Allowed_Blocks::register();
		Seo::register();
		Seo_Admin::register();
		Breadcrumbs::register();
		Sitemap::register();
		Schema\Graph::register();
		Forms\Handler::register();
		Forms\Leads::register();
		Forms\Notifications::register();
		Forms\Block_Forms::register();
		Forms\Calculator::register();
		Forms\Estimates::register();
		Forms\Lead_Sections::register();
		Callback::register();
		Forms\Leader_Messages::register();
		Forms\Review_Form::register();
		Forms\Resume_Form::register();
		Forms\Contact_Form::register();
		Cookie::register();
		Settings::register();
		Blocks::register();
		Diagram::register();
		Document::register();
		Icons::register();
		Hero_Art::register();
		Images::register();
		Files::register();
		Import\Admin::register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'trust demo', CLI\Demo_Command::class );
			\WP_CLI::add_command( 'trust images', CLI\Images_Command::class );
			\WP_CLI::add_command( 'trust import', CLI\Import_Command::class );
		}
	}
}
