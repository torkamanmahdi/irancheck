/* global wp */
( function () {
	'use strict';

	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var TextControl = wp.components.TextControl;
	var SelectControl = wp.components.SelectControl;
	var CheckboxControl = wp.components.CheckboxControl;

	var TYPES = [
		{ key: 'http', label: 'HTTP' },
		{ key: 'ping', label: __( 'Ping', 'irancheck' ) },
		{ key: 'tcp', label: 'TCP' },
		{ key: 'dns', label: 'DNS' },
	];

	wp.blocks.registerBlockType( 'irancheck/checker', {
		edit: function ( props ) {
			var attrs = props.attributes;
			var types = ( attrs.types || '' ).split( ',' ).filter( Boolean );

			function toggleType( key, on ) {
				var next = types.filter( function ( t ) {
					return t !== key;
				} );
				if ( on ) {
					next.push( key );
				}
				props.setAttributes( { types: next.join( ',' ) } );
			}

			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: __( 'Checker settings', 'irancheck' ) },
						el( TextControl, {
							label: __( 'Title', 'irancheck' ),
							value: attrs.title,
							onChange: function ( v ) {
								props.setAttributes( { title: v } );
							},
						} ),
						el( SelectControl, {
							label: __( 'Check from', 'irancheck' ),
							value: attrs.scope,
							options: [
								{ value: 'both', label: __( 'Iran and the world', 'irancheck' ) },
								{ value: 'iran', label: __( 'Iran only', 'irancheck' ) },
								{ value: 'world', label: __( 'World only', 'irancheck' ) },
							],
							onChange: function ( v ) {
								props.setAttributes( { scope: v } );
							},
						} ),
						TYPES.map( function ( t ) {
							return el( CheckboxControl, {
								key: t.key,
								label: t.label,
								checked: types.indexOf( t.key ) !== -1,
								onChange: function ( on ) {
									toggleType( t.key, on );
								},
							} );
						} )
					)
				),
				el(
					'div',
					{ className: 'irancheck irancheck-editor' },
					el( 'strong', { className: 'irancheck-title' }, attrs.title ),
					el(
						'div',
						{ className: 'irancheck-row' },
						el( 'input', { className: 'irancheck-input', type: 'text', placeholder: 'example.ir', disabled: true } ),
						el( 'button', { className: 'irancheck-btn', type: 'button', disabled: true }, __( 'Check', 'irancheck' ) )
					),
					el( 'p', { className: 'irancheck-credit' }, __( 'Visitors will see live results here.', 'irancheck' ) )
				)
			);
		},
		save: function () {
			return null;
		},
	} );
}() );
