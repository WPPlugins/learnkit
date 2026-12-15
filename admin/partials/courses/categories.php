<?php
/**
 * Admin page: Course Categories, Tags, and Difficulty Levels
 *
 * @package LearnKit
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$learnkit_args = \LearnKit\Admin\Screens::args( 'learnkit-categories' );
$current_tab   = $learnkit_args['tab'];
$allowed_tabs = [ 'categories', 'tags' ];
if ( ! in_array( $current_tab, $allowed_tabs, true ) ) {
	$current_tab = 'categories';
}

$tab_config = [
	'categories' => [
		'label'        => __( 'Categories', 'learnkit' ),
		'taxonomy'     => 'learnkit_course_cat',
		'hierarchical' => true,
		'placeholder'  => __( 'e.g. Web Development', 'learnkit' ),
	],
	'tags'       => [
		'label'        => __( 'Tags', 'learnkit' ),
		'taxonomy'     => 'learnkit_course_tag',
		'hierarchical' => false,
		'placeholder'  => __( 'e.g. javascript', 'learnkit' ),
	],
];

$cfg      = $tab_config[ $current_tab ];
$taxonomy = $cfg['taxonomy'];
$terms    = get_terms( [
	'taxonomy'   => $taxonomy,
	'hide_empty' => false,
	'orderby'    => 'name',
	'order'      => 'ASC',
] );
$terms = is_wp_error( $terms ) ? [] : $terms;

// Build parent list for hierarchical taxonomies
$parent_options = [];
if ( $cfg['hierarchical'] ) {
	foreach ( $terms as $t ) {
		if ( 0 === (int) $t->parent ) {
			$parent_options[ $t->term_id ] = $t->name;
		}
	}
}

?>
<div class="wrap learnkit-page">
<?php echo wp_kses_post( \LearnKit\Admin\Screens::notice( 'learnkit-categories' ) ); ?>
<div class="lk-main-card">

	<div class="lk-card-page-header">
		<div class="lk-card-page-header-main">
			<h1 class="lk-page-title"><?php esc_html_e( 'Course Taxonomy', 'learnkit' ); ?></h1>
		</div>
	</div>

	<div class="lk-card-toolbar">
		<nav class="lk-tabs">
			<?php foreach ( $tab_config as $slug => $tab ) : ?>
				<a href="<?php echo esc_url( \LearnKit\Admin\Screens::url( 'learnkit-categories', [ 'tab' => $slug ] ) ); ?>"
				   class="lk-tab-link<?php echo $current_tab === $slug ? ' active' : ''; ?>">
					<?php echo esc_html( $tab['label'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>
	</div>

	<div class="lk-taxonomy-layout">

		<!-- ── ADD / EDIT FORM ─────────────────────────────────── -->
		<div class="lk-taxonomy-form-panel">
			<div class="lk-tax-form-title" id="lk-form-heading">
				<?php
				/* translators: %s: value */
				echo esc_html( sprintf( __( 'Add New %s', 'learnkit' ), esc_html( $cfg['label'] ) ) );
				?>
			</div>

			<form id="lk-term-form" novalidate>
				<input type="hidden" id="lk-term-id" value="0">
				<input type="hidden" id="lk-taxonomy" value="<?php echo esc_attr( $taxonomy ); ?>">

				<div class="lk-field-group">
					<label class="lk-field-label" for="lk-term-name">
						<?php esc_html_e( 'Name', 'learnkit' ); ?>
						<span class="lk-required">*</span>
					</label>
					<input type="text" id="lk-term-name" class="lk-field-input"
					       placeholder="<?php echo esc_attr( $cfg['placeholder'] ); ?>">
					<p class="lk-field-hint"><?php esc_html_e( 'The name is how it appears on your site.', 'learnkit' ); ?></p>
				</div>

				<div class="lk-field-group">
					<label class="lk-field-label" for="lk-term-slug">
						<?php esc_html_e( 'Slug', 'learnkit' ); ?>
					</label>
					<input type="text" id="lk-term-slug" class="lk-field-input"
					       placeholder="<?php esc_attr_e( 'auto-generated', 'learnkit' ); ?>">
					<p class="lk-field-hint"><?php esc_html_e( 'URL-friendly version of the name. Leave blank to auto-generate.', 'learnkit' ); ?></p>
				</div>

				<?php if ( $cfg['hierarchical'] ) : ?>
				<div class="lk-field-group">
					<label class="lk-field-label" for="lk-term-parent">
						<?php esc_html_e( 'Parent Category', 'learnkit' ); ?>
					</label>
					<select id="lk-term-parent" class="lk-field-input">
						<option value="0"><?php esc_html_e( '— None —', 'learnkit' ); ?></option>
						<?php foreach ( $parent_options as $pid => $pname ) : ?>
							<option value="<?php echo esc_attr( $pid ); ?>"><?php echo esc_html( $pname ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="lk-field-hint"><?php esc_html_e( 'Assign a parent to create a sub-category.', 'learnkit' ); ?></p>
				</div>
				<?php endif; ?>

				<div class="lk-field-group">
					<label class="lk-field-label" for="lk-term-desc">
						<?php esc_html_e( 'Description', 'learnkit' ); ?>
					</label>
					<textarea id="lk-term-desc" class="lk-field-input" rows="4"
					          placeholder="<?php esc_attr_e( 'Optional description…', 'learnkit' ); ?>"></textarea>
					<p class="lk-field-hint"><?php esc_html_e( 'Short description — may be displayed by some themes.', 'learnkit' ); ?></p>
				</div>

				<div class="lk-tax-form-actions">
					<button type="submit" class="lk-btn lk-btn-primary" id="lk-term-submit">
						<?php
						/* translators: %s: value */
						echo esc_html( sprintf( __( 'Add %s', 'learnkit' ), esc_html( $cfg['label'] ) ) );
						?>
					</button>
					<button type="button" class="lk-btn lk-btn-outline" id="lk-term-cancel" style="display:none;">
						<?php esc_html_e( 'Cancel', 'learnkit' ); ?>
					</button>
				</div>
				<p id="lk-term-msg" class="lk-term-msg" style="display:none;"></p>
			</form>
		</div><!-- /.lk-taxonomy-form-panel -->

		<!-- ── TERM TABLE ──────────────────────────────────────── -->
		<div class="lk-taxonomy-table-panel">
			<div class="lk-tax-table-header">
				<span class="lk-tax-count">
					<?php
					/* translators: 1: count, 2: label */
					$learnkit_count_label = _n( '%1$s %2$s', '%1$s %2$s', count( $terms ), 'learnkit' );
					printf(
						esc_html( $learnkit_count_label ),
						'<strong>' . count( $terms ) . '</strong>',
						esc_html( $cfg['label'] )
					); ?>
				</span>
				<input type="search" id="lk-term-search" class="lk-field-input lk-tax-search"
				       placeholder="<?php esc_attr_e( 'Search…', 'learnkit' ); ?>">
			</div>

			<?php if ( empty( $terms ) ) : ?>
			<div class="lk-empty-state lk-empty-state--sm">
				<div class="lk-empty-icon">🏷️</div>
				<p class="lk-empty-title">
					<?php
					/* translators: %s: value */
					echo esc_html( sprintf( __( 'No %s yet', 'learnkit' ), esc_html( strtolower( $cfg['label'] ) ) ) );
					?>
				</p>
				<p class="lk-empty-desc"><?php esc_html_e( 'Use the form to add your first one.', 'learnkit' ); ?></p>
			</div>
			<?php else : ?>
			<table class="lk-data-table" id="lk-terms-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Name', 'learnkit' ); ?></th>
						<th><?php esc_html_e( 'Slug', 'learnkit' ); ?></th>
						<?php if ( $cfg['hierarchical'] ) : ?>
						<th><?php esc_html_e( 'Parent', 'learnkit' ); ?></th>
						<?php endif; ?>
						<th class="lk-col-center"><?php esc_html_e( 'Count', 'learnkit' ); ?></th>
						<th class="lk-col-actions"><?php esc_html_e( 'Actions', 'learnkit' ); ?></th>
					</tr>
				</thead>
				<tbody>
				<?php foreach ( $terms as $term ) :
					$parent_name = ( $cfg['hierarchical'] && $term->parent )
						? get_term_field( 'name', $term->parent, $taxonomy )
						: '—';
				?>
				<tr data-term-id="<?php echo esc_attr( $term->term_id ); ?>"
				    data-name="<?php echo esc_attr( $term->name ); ?>"
				    data-slug="<?php echo esc_attr( $term->slug ); ?>"
				    data-parent="<?php echo esc_attr( $term->parent ); ?>"
				    data-desc="<?php echo esc_attr( $term->description ); ?>">
					<td>
						<strong class="lk-term-name"><?php echo esc_html( $term->name ); ?></strong>
						<?php if ( ! empty( $term->description ) ) : ?>
							<p class="lk-cell-meta"><?php echo esc_html( wp_trim_words( $term->description, 10 ) ); ?></p>
						<?php endif; ?>
					</td>
					<td><code class="lk-term-slug"><?php echo esc_html( $term->slug ); ?></code></td>
					<?php if ( $cfg['hierarchical'] ) : ?>
					<td><?php echo esc_html( is_wp_error( $parent_name ) ? '—' : $parent_name ); ?></td>
					<?php endif; ?>
					<td class="lk-col-center">
						<span class="lk-count-badge"><?php echo (int) $term->count; ?></span>
					</td>
					<td class="lk-col-actions">
						<div class="lk-action-cell">
							<button type="button" class="lk-action-icon-btn lk-term-edit-btn"
							        title="<?php esc_attr_e( 'Edit', 'learnkit' ); ?>">
								<span class="dashicons dashicons-edit"></span>
							</button>
							<div class="lk-dots-wrap">
								<button type="button" class="lk-dots-btn" aria-label="<?php esc_attr_e( 'More actions', 'learnkit' ); ?>">•••</button>
								<div class="lk-dots-menu">
									<button type="button" class="lk-term-edit-btn">
										<span class="dashicons dashicons-edit"></span>
										<?php esc_html_e( 'Edit', 'learnkit' ); ?>
									</button>
									<hr>
									<button type="button" class="lk-term-delete-btn lk-menu-danger">
										<span class="dashicons dashicons-trash"></span>
										<?php esc_html_e( 'Delete', 'learnkit' ); ?>
									</button>
								</div>
							</div>
						</div>
					</td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>

			<div id="lk-terms-empty-search" class="lk-empty-state lk-empty-state--sm" style="display:none;">
				<p class="lk-empty-title"><?php esc_html_e( 'No results found.', 'learnkit' ); ?></p>
			</div>
		</div><!-- /.lk-taxonomy-table-panel -->

	</div><!-- /.lk-taxonomy-layout -->

</div><!-- /.lk-main-card -->
</div><!-- /.wrap -->

<?php
wp_enqueue_script( 'learnkit-categories' );
wp_add_inline_script(
	'learnkit-categories',
	'var learnkitCategories = ' . wp_json_encode(
		[
			'termNonce'    => wp_create_nonce( 'learnkit_term_nonce' ),
			'taxonomy'     => (string) $taxonomy,
			'hierarchical' => (bool) $cfg['hierarchical'],
			'i18n'         => [
				'addNew'                 => sprintf(
					/* translators: %s: value */
					__( 'Add New %s', 'learnkit' ),
					$cfg['label']
				),
				'edit'                   => sprintf(
					/* translators: %s: value */
					__( 'Edit %s', 'learnkit' ),
					$cfg['label']
				),
				'add'                    => sprintf(
					/* translators: %s: value */
					__( 'Add %s', 'learnkit' ),
					$cfg['label']
				),
				'update'                 => __( 'Update', 'learnkit' ),
				'saving'                 => __( 'Saving…', 'learnkit' ),
				'nameIsRequired'         => __( 'Name is required.', 'learnkit' ),
				'addedSuccessfully'      => __( 'Added successfully.', 'learnkit' ),
				'updatedSuccessfully'    => __( 'Updated successfully.', 'learnkit' ),
				'errorSavingPleaseTry'   => __( 'Error saving. Please try again.', 'learnkit' ),
				'couldNotDelete'         => __( 'Could not delete.', 'learnkit' ),
				'requestFailedPleaseTry' => __( 'Request failed. Please try again.', 'learnkit' ),
				'edit2'                  => __( 'Edit', 'learnkit' ),
				'delete'                 => __( 'Delete', 'learnkit' ),
				'coursesUseItAnd'        => __( 'courses use it and will be unassigned.', 'learnkit' ),
				'name'                   => __( 'Name', 'learnkit' ),
				'slug'                   => __( 'Slug', 'learnkit' ),
				'parent'                 => __( 'Parent', 'learnkit' ),
				'count'                  => __( 'Count', 'learnkit' ),
				'actions'                => __( 'Actions', 'learnkit' ),
			],
		]
	) . ';',
	'before'
);
?>
