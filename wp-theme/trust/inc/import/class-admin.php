<?php
/**
 * Пункт меню «Загрузить готовый материал» (только администратор): загрузка файла, проверка,
 * выбор рубрики, тегов, родительской услуги, автора (у ответа — кто отвечает, тема, статьи по
 * теме) и публикации, создание. Ссылки на инструкцию для Claude и шаблоны.
 *
 * Шаг 1 — файл (ZIP или .md и картинки). Шаг 2 — экран проверки: данные материала, блоки, файлы,
 * предупреждения, ошибки (с ошибками создать нельзя) и настройки. Шаг 3 — ссылки на созданный
 * материал. Между шагами пакет лежит во временной папке (Trust\Import\Package).
 *
 * @package Trust
 */

namespace Trust\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Страница импорта в админке.
 */
final class Admin {

	/**
	 * Адрес страницы (page=…).
	 */
	public const SLUG = 'trust-import';

	/**
	 * Регистрирует хуки.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_trust_import_upload', array( self::class, 'upload' ) );
		add_action( 'admin_post_trust_import_create', array( self::class, 'create' ) );
	}

	/**
	 * Пункт меню.
	 */
	public static function menu(): void {
		add_menu_page( __( 'Загрузить готовый материал', 'trust' ), __( 'Загрузить готовый материал', 'trust' ), 'manage_options', self::SLUG, array( self::class, 'page' ), 'dashicons-upload', 6 );
	}

	/**
	 * Адрес страницы с параметрами.
	 *
	 * @param array $args Параметры.
	 */
	public static function url( array $args = array() ): string {
		return add_query_arg( array_merge( array( 'page' => self::SLUG ), $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Шаг 1: файлы → пакет → экран проверки.
	 */
	public static function upload(): void {
		check_admin_referer( 'trust_import_upload' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостаточно прав.', 'trust' ), 403 );
		}
		$files = array();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotValidated, WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- загруженные файлы: имена проверяет Package.
		$upload = $_FILES['material'] ?? array();
		foreach ( (array) ( $upload['name'] ?? array() ) as $i => $name ) {
			if ( UPLOAD_ERR_OK === (int) ( $upload['error'][ $i ] ?? UPLOAD_ERR_NO_FILE ) && is_uploaded_file( (string) $upload['tmp_name'][ $i ] ) ) {
				$files[] = array(
					'name' => wp_unslash( (string) $name ),
					'path' => (string) $upload['tmp_name'][ $i ],
				);
			} elseif ( UPLOAD_ERR_NO_FILE !== (int) ( $upload['error'][ $i ] ?? UPLOAD_ERR_NO_FILE ) ) {
				/* translators: %s: имя файла. */
				self::redirect_error( sprintf( __( 'Файл «%s» не загрузился (слишком большой для сервера или ошибка связи).', 'trust' ), $name ) );
			}
		}
		if ( ! $files ) {
			self::redirect_error( __( 'Выберите файл материала: ZIP-архив или .md.', 'trust' ) );
		}
		$package = Package::create( $files );
		if ( is_wp_error( $package ) ) {
			self::redirect_error( $package->get_error_message() );
		}
		wp_safe_redirect( self::url( array( 'token' => $package->token() ) ) );
		exit;
	}

	/**
	 * Шаг 2: создание материала с выбранными настройками.
	 */
	public static function create(): void {
		check_admin_referer( 'trust_import_create' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Недостаточно прав.', 'trust' ), 403 );
		}
		$token   = sanitize_key( wp_unslash( $_POST['token'] ?? '' ) );
		$package = Package::open( $token );
		if ( is_wp_error( $package ) ) {
			self::redirect_error( $package->get_error_message() );
		}
		$ints     = static fn( string $key ): array => array_values( array_filter( array_map( 'intval', (array) wp_unslash( $_POST[ $key ] ?? array() ) ) ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- приводится к числам.
		$new_tags = array_filter( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_POST['new_tags'] ?? '' ) ) ) ), 'strlen' );
		$options  = array(
			'status'   => sanitize_key( wp_unslash( $_POST['status'] ?? 'publish' ) ),
			'date'     => sanitize_text_field( wp_unslash( $_POST['date'] ?? '' ) ),
			'author'   => absint( $_POST['author'] ?? 0 ),
			'category' => absint( $_POST['category'] ?? 0 ),
			'tags'     => $ints( 'tags' ),
			'new_tags' => $new_tags,
			'parent'   => absint( $_POST['parent'] ?? 0 ),
			'expert'   => absint( $_POST['expert'] ?? 0 ),
			'topic'    => absint( $_POST['topic'] ?? 0 ),
			'related'  => $ints( 'related' ),
		);
		$id       = Importer::run( $package, $options );
		if ( is_wp_error( $id ) ) {
			set_transient( 'trust_import_error_' . get_current_user_id(), $id->get_error_message(), 10 * MINUTE_IN_SECONDS );
			set_transient( 'trust_import_choice_' . get_current_user_id(), $options, 10 * MINUTE_IN_SECONDS );
			wp_safe_redirect( self::url( array( 'token' => $package->token() ) ) );
			exit;
		}
		$package->delete();
		wp_safe_redirect( self::url( array( 'created' => $id ) ) );
		exit;
	}

	/**
	 * Возврат на шаг 1 с ошибкой.
	 *
	 * @param string $message Текст.
	 */
	private static function redirect_error( string $message ): void {
		set_transient( 'trust_import_error_' . get_current_user_id(), $message, 10 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::url() );
		exit;
	}

	/**
	 * Сообщение об ошибке прошлого шага (и сохранённый выбор).
	 *
	 * @return array{0: string, 1: array}
	 */
	private static function flash(): array {
		$user  = get_current_user_id();
		$error = (string) get_transient( 'trust_import_error_' . $user );
		$saved = get_transient( 'trust_import_choice_' . $user );
		delete_transient( 'trust_import_error_' . $user );
		delete_transient( 'trust_import_choice_' . $user );
		return array( $error, is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Страница: шаг по параметрам адреса.
	 */
	public static function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		list( $error, $saved ) = self::flash();
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- только показ.
		$token   = isset( $_GET['token'] ) ? sanitize_key( wp_unslash( $_GET['token'] ) ) : '';
		$created = isset( $_GET['created'] ) ? absint( $_GET['created'] ) : 0;
		// phpcs:enable
		echo '<div class="wrap trust-import">';
		echo '<h1>' . esc_html__( 'Загрузить готовый материал', 'trust' ) . '</h1>';
		if ( '' !== $error ) {
			echo '<div class="notice notice-error"><p>' . nl2br( esc_html( $error ) ) . '</p></div>';
		}
		if ( $created ) {
			self::done( $created );
		} elseif ( '' !== $token ) {
			self::review( $token, $saved );
		} else {
			self::start();
		}
		echo '</div>';
	}

	/**
	 * Шаг 1: форма загрузки и документы.
	 */
	private static function start(): void {
		?>
		<p><?php esc_html_e( 'Загрузите материал, подготовленный в Claude по инструкции: статью блога, страницу услуги или ответ на вопрос. Сайт проверит файл и покажет, что получится; рубрику, теги, родительскую услугу, автора и публикацию вы выберете на следующем шаге.', 'trust' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" class="trust-import__upload">
			<input type="hidden" name="action" value="trust_import_upload">
			<?php wp_nonce_field( 'trust_import_upload' ); ?>
			<p>
				<label for="trust-import-file"><strong><?php esc_html_e( 'Файл материала', 'trust' ); ?></strong></label><br>
				<input type="file" id="trust-import-file" name="material[]" multiple required accept=".zip,.md,.markdown,image/*,.svg,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.rar,.7z,.txt">
			</p>
			<p class="description">
				<?php
				/* translators: %s: размер. */
				echo esc_html( sprintf( __( 'ZIP-архив (файл .md и картинки) или файл .md — картинки и файлы тогда выберите вместе с ним. Не больше %s.', 'trust' ), size_format( min( Package::MAX_BYTES, wp_max_upload_size() ) ) ) );
				?>
			</p>
			<?php submit_button( __( 'Проверить', 'trust' ), 'primary', 'submit', false ); ?>
		</form>
		<h2><?php esc_html_e( 'Инструкция и шаблоны для Claude', 'trust' ); ?></h2>
		<p><?php esc_html_e( 'Отправьте в Claude текст материала, картинки и инструкцию — Claude соберёт файл для загрузки. Шаблоны показывают все варианты текста и блоков для каждого типа.', 'trust' ); ?></p>
		<ul class="trust-import__docs">
			<?php foreach ( Docs::files() as $file => $label ) : ?>
				<li><a href="<?php echo esc_url( Docs::url( $file ) ); ?>" download><?php echo esc_html( $label ); ?></a> <span class="description">(<?php echo esc_html( $file ); ?>)</span></li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Шаг 2: проверка и настройки.
	 *
	 * @param string $token Метка пакета.
	 * @param array  $saved Выбор прошлой попытки.
	 */
	private static function review( string $token, array $saved ): void {
		$package = Package::open( $token );
		if ( is_wp_error( $package ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $package->get_error_message() ) . '</p></div>';
			echo '<p><a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Загрузить файл', 'trust' ) . '</a></p>';
			return;
		}
		$report = Importer::check( $package );
		$type   = $report['type'];
		$meta   = $report['meta'];
		$rows   = array(
			__( 'Файл', 'trust' )        => $package->name(),
			__( 'Тип', 'trust' )         => Importer::TYPES[ $type ],
			__( 'H1', 'trust' )          => $report['h1'],
			__( 'Адрес', 'trust' )       => $report['slug'],
			__( 'SEO title', 'trust' )   => $meta['title'] ?? '',
			__( 'Description', 'trust' ) => $meta['description'] ?? '',
		);
		if ( 'article' === $type ) {
			$rows[ __( 'Анонс', 'trust' ) ]   = $meta['excerpt'] ?? '';
			$rows[ __( 'Обложка', 'trust' ) ] = $meta['cover'] ?? '';
		}
		if ( 'answer' === $type ) {
			$rows[ __( 'Спросил', 'trust' ) ] = $meta['asker'] ?? '';
			$rows[ __( 'Вопрос', 'trust' ) ]  = $report['question'];
		}
		$rows[ __( 'Блоки', 'trust' ) ] = implode( ', ', $report['blocks'] );
		$files                          = array();
		foreach ( $report['files'] as $name => $alt ) {
			$files[] = '' !== $alt ? $name . ' — ' . $alt : $name;
		}
		$rows[ __( 'Картинки и файлы', 'trust' ) ] = implode( "\n", $files );
		?>
		<table class="widefat striped trust-import__report">
			<tbody>
				<?php foreach ( $rows as $label => $value ) : ?>
					<tr><th scope="row"><?php echo esc_html( $label ); ?></th><td><?php echo '' !== (string) $value ? nl2br( esc_html( (string) $value ) ) : '<span class="description">—</span>'; ?></td></tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php if ( $report['warnings'] ) : ?>
			<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'Обратите внимание:', 'trust' ); ?></strong></p><ul>
				<?php foreach ( $report['warnings'] as $warning ) : ?>
					<li><?php echo esc_html( Importer::line( $warning ) ); ?></li>
				<?php endforeach; ?>
			</ul></div>
		<?php endif; ?>
		<?php if ( $report['errors'] ) : ?>
			<div class="notice notice-error inline trust-import__errors"><p><strong>
				<?php
				/* translators: %d: число ошибок. */
				echo esc_html( sprintf( _n( 'В файле %d ошибка — материал не создан. Исправьте файл и загрузите снова.', 'В файле %d ошибок — материал не создан. Исправьте файл и загрузите снова.', count( $report['errors'] ), 'trust' ), count( $report['errors'] ) ) );
				?>
			</strong></p><ul>
				<?php foreach ( $report['errors'] as $item ) : ?>
					<li><?php echo esc_html( Importer::line( $item ) ); ?></li>
				<?php endforeach; ?>
			</ul></div>
			<p><a class="button button-primary" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Загрузить другой файл', 'trust' ); ?></a></p>
			<?php
			return;
		endif;
		self::options_form( $token, $type, $saved );
	}

	/**
	 * Настройки создания по типу материала.
	 *
	 * @param string $token Метка пакета.
	 * @param string $type  Тип материала.
	 * @param array  $saved Выбор прошлой попытки.
	 */
	private static function options_form( string $token, string $type, array $saved ): void {
		$saved   = wp_parse_args(
			$saved,
			array(
				'status'   => 'publish',
				'date'     => '',
				'author'   => 0,
				'category' => 0,
				'tags'     => array(),
				'new_tags' => array(),
				'parent'   => 0,
				'expert'   => 0,
				'topic'    => 0,
				'related'  => array(),
			)
		);
		$select  = static function ( string $name, array $choices, $current, string $none, bool $multiple = false ): void {
			printf( '<select id="trust-import-%1$s" name="%1$s%2$s"%3$s>', esc_attr( $name ), $multiple ? '[]' : '', $multiple ? ' multiple size="8" style="min-width:320px"' : '' );
			if ( ! $multiple ) {
				echo '<option value="0">' . esc_html( $none ) . '</option>';
			}
			foreach ( $choices as $value => $label ) {
				$on = $multiple ? in_array( (int) $value, array_map( 'intval', (array) $current ), true ) : (int) $current === (int) $value;
				echo '<option value="' . esc_attr( (string) $value ) . '"' . ( $on ? ' selected' : '' ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select>';
		};
		$terms   = static function ( string $taxonomy ): array {
			$list = array();
			foreach ( get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
				)
			) as $term ) {
				$list[ $term->term_id ] = $term->name;
			}
			return $list;
		};
		$posts   = static function ( array $args ): array {
			$list = array();
			foreach ( get_posts(
				array_merge(
					array(
						'posts_per_page' => 500, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- список выбора в админке.
						'orderby'        => 'title',
						'order'          => 'ASC',
					),
					$args
				)
			) as $post ) {
				$list[ $post->ID ] = $post->post_title;
			}
			return $list;
		};
		$authors = array();
		foreach ( get_users(
			array(
				'capability' => 'edit_posts',
				'orderby'    => 'display_name',
			)
		) as $user ) {
			$authors[ $user->ID ] = $user->display_name . ' (' . $user->user_login . ')';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="trust-import__create">
			<input type="hidden" name="action" value="trust_import_create">
			<input type="hidden" name="token" value="<?php echo esc_attr( $token ); ?>">
			<?php wp_nonce_field( 'trust_import_create' ); ?>
			<h2><?php esc_html_e( 'Куда и как опубликовать', 'trust' ); ?></h2>
			<table class="form-table" role="presentation"><tbody>
				<?php if ( 'article' === $type ) : ?>
					<tr><th scope="row"><label for="trust-import-category"><?php esc_html_e( 'Рубрика', 'trust' ); ?></label></th><td><?php $select( 'category', $terms( 'category' ), $saved['category'], __( '— без рубрики (рубрика по умолчанию) —', 'trust' ) ); ?></td></tr>
				<?php endif; ?>
				<?php if ( 'answer' === $type ) : ?>
					<tr><th scope="row"><label for="trust-import-topic"><?php esc_html_e( 'Тема вопроса', 'trust' ); ?></label></th><td><?php $select( 'topic', $terms( 'question_topic' ), $saved['topic'], __( '— без темы —', 'trust' ) ); ?></td></tr>
					<tr><th scope="row"><label for="trust-import-expert"><?php esc_html_e( 'Отвечает', 'trust' ); ?></label></th><td><?php $select( 'expert', $posts( array( 'post_type' => 'team' ) ), $saved['expert'], __( '— не выбран —', 'trust' ) ); ?></td></tr>
				<?php endif; ?>
				<?php if ( 'service' !== $type ) : ?>
					<tr><th scope="row"><label for="trust-import-tags"><?php esc_html_e( 'Теги', 'trust' ); ?></label></th><td>
						<?php $select( 'tags', $terms( 'post_tag' ), $saved['tags'], '', true ); ?>
						<p class="description"><?php esc_html_e( 'Несколько — с Ctrl (на Mac — Cmd). Новые теги — через запятую:', 'trust' ); ?></p>
						<input type="text" class="regular-text" name="new_tags" value="<?php echo esc_attr( implode( ', ', (array) $saved['new_tags'] ) ); ?>" aria-label="<?php esc_attr_e( 'Новые теги через запятую', 'trust' ); ?>">
					</td></tr>
				<?php endif; ?>
				<?php if ( 'answer' === $type ) : ?>
					<tr><th scope="row"><label for="trust-import-related"><?php esc_html_e( 'Статьи по теме', 'trust' ); ?></label></th><td><?php $select( 'related', $posts( array( 'post_type' => 'post' ) ), $saved['related'], '', true ); ?><p class="description"><?php esc_html_e( 'Необязательно: без выбора — статьи по тегам ответа.', 'trust' ); ?></p></td></tr>
				<?php endif; ?>
				<?php if ( 'service' === $type ) : ?>
					<tr><th scope="row"><label for="trust-import-parent"><?php esc_html_e( 'Родительская услуга', 'trust' ); ?></label></th><td>
						<?php
						$select(
							'parent',
							$posts(
								array(
									'post_type'  => 'page',
									'meta_key'   => '_wp_page_template', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- список услуг в админке.
									'meta_value' => Importer::SERVICE_TEMPLATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- список услуг в админке.
								)
							),
							$saved['parent'],
							__( '— основная услуга (без родителя) —', 'trust' )
						);
						?>
						<p class="description"><?php esc_html_e( 'Новая услуга станет дочерней: /основная-услуга/новая-услуга/. Меню сайта не меняется.', 'trust' ); ?></p>
					</td></tr>
				<?php endif; ?>
				<?php if ( 'answer' !== $type ) : ?>
					<tr><th scope="row"><label for="trust-import-author"><?php esc_html_e( 'Автор', 'trust' ); ?></label></th><td><?php $select( 'author', $authors, $saved['author'], __( '— не выбран (вы) —', 'trust' ) ); ?></td></tr>
				<?php endif; ?>
				<tr><th scope="row"><?php esc_html_e( 'Публикация', 'trust' ); ?></th><td>
					<fieldset>
						<legend class="screen-reader-text"><?php esc_html_e( 'Публикация', 'trust' ); ?></legend>
						<label><input type="radio" name="status" value="publish"<?php checked( 'publish', $saved['status'] ); ?>> <?php esc_html_e( 'Сейчас', 'trust' ); ?></label><br>
						<label><input type="radio" name="status" value="future"<?php checked( 'future', $saved['status'] ); ?>> <?php esc_html_e( 'Отложенная:', 'trust' ); ?></label>
						<input type="datetime-local" name="date" value="<?php echo esc_attr( str_replace( ' ', 'T', (string) $saved['date'] ) ); ?>" aria-label="<?php esc_attr_e( 'Дата и время публикации', 'trust' ); ?>">
						<span class="description"><?php echo esc_html( sprintf( /* translators: %s: часовой пояс. */ __( 'время сайта (%s)', 'trust' ), wp_timezone_string() ) ); ?></span><br>
						<label><input type="radio" name="status" value="draft"<?php checked( 'draft', $saved['status'] ); ?>> <?php esc_html_e( 'Черновик', 'trust' ); ?></label>
					</fieldset>
				</td></tr>
			</tbody></table>
			<?php submit_button( __( 'Создать', 'trust' ), 'primary', 'submit', false ); ?>
			<a class="button" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Загрузить другой файл', 'trust' ); ?></a>
		</form>
		<?php
	}

	/**
	 * Шаг 3: материал создан.
	 *
	 * @param int $id Запись.
	 */
	private static function done( int $id ): void {
		$post = get_post( $id );
		if ( ! $post ) {
			return;
		}
		$status = get_post_status_object( $post->post_status );
		$view   = 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post );
		echo '<div class="notice notice-success"><p>';
		/* translators: 1: название, 2: статус. */
		echo esc_html( sprintf( __( 'Создано: «%1$s» — %2$s.', 'trust' ), $post->post_title, $status ? mb_strtolower( $status->label ) : $post->post_status ) );
		if ( 'future' === $post->post_status ) {
			/* translators: %s: дата. */
			echo ' ' . esc_html( sprintf( __( 'Публикация: %s.', 'trust' ), get_the_date( 'j F Y, H:i', $post ) ) );
		}
		echo '</p></div>';
		echo '<p class="trust-import__links">';
		echo '<a class="button button-primary" href="' . esc_url( (string) $view ) . '">' . esc_html( 'publish' === $post->post_status ? __( 'Открыть на сайте', 'trust' ) : __( 'Предпросмотр', 'trust' ) ) . '</a> ';
		echo '<a class="button" href="' . esc_url( (string) get_edit_post_link( $post, 'url' ) ) . '">' . esc_html__( 'Редактировать', 'trust' ) . '</a> ';
		echo '<a class="button" href="' . esc_url( self::url() ) . '">' . esc_html__( 'Загрузить ещё', 'trust' ) . '</a>';
		echo '</p>';
	}
}
