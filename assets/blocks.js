/**
 * Popfeed's blocks, written without a build step: "Was this page helpful?" places the Page helpful thumbs, and
 * "Feedback button" places a button that opens the feedback form. Both are drawn by PHP on the site
 * (popfeed_register_content in popfeed.php); here they show a preview, and say when the site has no widget for them.
 */
( function ( blocks, element, blockEditor, components, i18n ) {
	var el = element.createElement;
	var __ = i18n.__;
	var useBlockProps = blockEditor.useBlockProps;
	var RichText = blockEditor.RichText;
	var data = window.popfeedBlocks || {};

	var thumb = function ( down ) {
		return el(
			'svg',
			{ viewBox: '0 0 24 24', width: 22, height: 22, fill: 'none', stroke: 'currentColor', strokeWidth: 1.8, strokeLinecap: 'round', strokeLinejoin: 'round', 'aria-hidden': true, style: down ? { transform: 'rotate(180deg)' } : null },
			el( 'path', { d: 'M7 10v11' } ),
			el( 'path', { d: 'M15 5.9 14 10h5.8a2 2 0 0 1 2 2.3l-1.4 7A2 2 0 0 1 18.4 21H4a1 1 0 0 1-1-1v-9a1 1 0 0 1 1-1h2.8a2 2 0 0 0 1.8-1.1L12 2a3.1 3.1 0 0 1 3 3.9Z' } )
		);
	};

	// The editor fills block icons (fill: currentColor), which would paint this outline as a solid shape
	var icon = el(
		'svg',
		{ viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor', strokeWidth: 2, strokeLinecap: 'round', strokeLinejoin: 'round', style: { fill: 'none' } },
		el( 'path', { d: 'M12 20l-3-3H7a3 3 0 0 1-3-3V8a3 3 0 0 1 3-3h10a3 3 0 0 1 3 3v6a3 3 0 0 1-3 3h-2l-3 3' } ),
		el( 'path', { d: 'M8 9.8h8' } ),
		el( 'path', { d: 'M8 13h5' } )
	);

	// A note under the preview when the site has no widget for this block yet
	var missing = function ( text ) {
		return el(
			'p',
			{ style: { margin: '10px 0 0', fontSize: '13px', color: '#757575' } },
			text,
			data.settingsUrl ? ' ' : null,
			data.settingsUrl ? el( 'a', { href: data.settingsUrl, target: '_blank', rel: 'noopener' }, __( 'Open Popfeed settings', 'popfeed' ) ) : null
		);
	};

	blocks.registerBlockType( 'popfeed/helpful', {
		apiVersion: 3,
		title: __( 'Was this page helpful?', 'popfeed' ),
		description: __( 'Popfeed thumbs, so readers can rate this page in one tap. They show once per page.', 'popfeed' ),
		category: 'widgets',
		icon: icon,
		keywords: [ 'popfeed', __( 'feedback', 'popfeed' ), __( 'rating', 'popfeed' ), __( 'thumbs', 'popfeed' ) ],
		supports: { html: false, multiple: false },
		edit: function () {
			var thumbStyle = { display: 'inline-flex', alignItems: 'center', justifyContent: 'center', width: 40, height: 40, border: '1px solid currentColor', borderRadius: 999, opacity: 0.75 };
			return el(
				'div',
				useBlockProps( { style: { margin: '2em 0' } } ),
				el(
					'div',
					{ style: { display: 'flex', alignItems: 'center', gap: 12, flexWrap: 'wrap' } },
					el( 'span', { style: { fontWeight: 600 } }, data.question || __( 'Was this page helpful?', 'popfeed' ) ),
					el( 'span', { style: thumbStyle }, thumb( false ) ),
					el( 'span', { style: thumbStyle }, thumb( true ) )
				),
				data.helpful ? null : missing( __( 'Connect a Page helpful widget in Popfeed settings, and the thumbs show here.', 'popfeed' ) )
			);
		},
		save: function () {
			return null;
		},
	} );

	blocks.registerBlockType( 'popfeed/button', {
		apiVersion: 3,
		title: __( 'Feedback button', 'popfeed' ),
		description: __( 'A button that opens your Popfeed feedback form.', 'popfeed' ),
		category: 'widgets',
		icon: icon,
		keywords: [ 'popfeed', __( 'feedback', 'popfeed' ), __( 'contact', 'popfeed' ) ],
		attributes: { label: { type: 'string', default: '' } },
		supports: { html: false },
		edit: function ( props ) {
			return el(
				'div',
				useBlockProps(),
				el(
					'span',
					{ className: 'wp-element-button', style: { display: 'inline-block', cursor: 'text' } },
					el( RichText, {
						tagName: 'span',
						value: props.attributes.label,
						placeholder: __( 'Send feedback', 'popfeed' ),
						allowedFormats: [],
						withoutInteractiveFormatting: true,
						onChange: function ( label ) {
							props.setAttributes( { label: label } );
						},
					} )
				),
				data.button ? null : missing( __( 'Connect a feedback button in Popfeed settings, and this opens its form.', 'popfeed' ) )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n );
