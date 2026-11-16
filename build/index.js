/**
 * Qowwa Forms for HubSpot — block editor script.
 *
 * Plain JavaScript (wp.element.createElement), no build step. 1.0.x shipped this
 * file as untranspiled JSX, which browsers can't parse, so the block could not be
 * inserted; 1.1.0 fixes that and previews the real form with ServerSideRender.
 */
(function (wp) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var registerBlockType = wp.blocks.registerBlockType;
	var be = wp.blockEditor || wp.editor;
	var InspectorControls = be.InspectorControls;
	var useBlockProps = be.useBlockProps;
	var c = wp.components;
	var __ = wp.i18n.__;
	var ServerSideRender = wp.serverSideRender;
	var D = 'qowwa-forms-for-hubspot';

	var TYPES = [
		{ value: 'text', label: __('Text', D) },
		{ value: 'email', label: __('Email', D) },
		{ value: 'tel', label: __('Phone', D) },
		{ value: 'url', label: __('Website / URL', D) },
		{ value: 'number', label: __('Number', D) },
		{ value: 'textarea', label: __('Paragraph', D) },
		{ value: 'select', label: __('Dropdown', D) },
		{ value: 'radio', label: __('Radio buttons', D) }
	];

	function colorPanel(label, value, onChange) {
		return el(
			'div',
			{ style: { marginBottom: '16px' } },
			el('p', null, el('strong', null, label)),
			el(c.ColorPicker, {
				color: value,
				onChange: function (v) { onChange(typeof v === 'string' ? v : v.hex); },
				onChangeComplete: function (v) { onChange(v.hex); }
			})
		);
	}

	registerBlockType('qowwa-forms-for-hubspot/form', {
		apiVersion: 2,
		title: __('Qowwa HubSpot Form', D),
		description: __('A customizable form that submits to HubSpot CRM', D),
		icon: 'email',
		category: 'widgets',
		keywords: ['hubspot', 'form', 'contact', 'crm', 'lead'],
		supports: { html: false },

		attributes: {
			formId: { type: 'string', default: '' },
			formName: { type: 'string', default: '' },
			primaryColor: { type: 'string', default: '#0066cc' },
			buttonColor: { type: 'string', default: '#0066cc' },
			successColor: { type: 'string', default: '#28a745' },
			errorColor: { type: 'string', default: '#dc3545' },
			fields: {
				type: 'array',
				default: [
					{ name: 'firstname', label: 'First Name', type: 'text', required: true },
					{ name: 'lastname', label: 'Last Name', type: 'text', required: true },
					{ name: 'email', label: 'Email', type: 'email', required: true },
					{ name: 'message', label: 'Message', type: 'textarea', required: false }
				]
			},
			buttonText: { type: 'string', default: 'Submit' },
			successMessage: { type: 'string', default: 'Thank you! Your form has been submitted successfully.' },
			redirectUrl: { type: 'string', default: '' }
		},

		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var fields = a.fields || [];
			var blockProps = useBlockProps ? useBlockProps() : {};

			function updateField(index, key, value) {
				set({
					fields: fields.map(function (f, i) {
						if (i !== index) return f;
						var copy = Object.assign({}, f);
						copy[key] = value;
						return copy;
					})
				});
			}
			function moveField(index, delta) {
				var to = index + delta;
				if (to < 0 || to >= fields.length) return;
				var copy = fields.slice();
				var item = copy.splice(index, 1)[0];
				copy.splice(to, 0, item);
				set({ fields: copy });
			}
			function addField() {
				set({ fields: fields.concat([{ name: 'field_' + Date.now(), label: __('New field', D), type: 'text', required: false }]) });
			}
			function removeField(index) {
				set({ fields: fields.filter(function (_, i) { return i !== index; }) });
			}

			var fieldPanels = fields.map(function (f, i) {
				var hasOptions = f.type === 'select' || f.type === 'radio';
				return el(
					'div',
					{ key: i, style: { marginBottom: '16px', padding: '12px', border: '1px solid #ddd', borderRadius: '4px' } },
					el(c.TextControl, { label: __('Label', D), value: f.label || '', onChange: function (v) { updateField(i, 'label', v); } }),
					el(c.TextControl, {
						label: __('HubSpot property name', D),
						help: __('Internal name, e.g. firstname, email, company', D),
						value: f.name || '',
						onChange: function (v) { updateField(i, 'name', v); }
					}),
					el(c.SelectControl, { label: __('Type', D), value: f.type || 'text', options: TYPES, onChange: function (v) { updateField(i, 'type', v); } }),
					hasOptions && el(c.TextareaControl, {
						label: __('Options', D),
						help: __('One per line. Use value=Label to send a different internal value.', D),
						value: Array.isArray(f.options) ? f.options.join('\n') : (f.options || ''),
						onChange: function (v) { updateField(i, 'options', v); }
					}),
					el(c.TextControl, { label: __('Help text (optional)', D), value: f.help || '', onChange: function (v) { updateField(i, 'help', v); } }),
					el(c.ToggleControl, { label: __('Required', D), checked: !!f.required, onChange: function (v) { updateField(i, 'required', v); } }),
					el(
						'div',
						{ style: { display: 'flex', gap: '8px', flexWrap: 'wrap' } },
						el(c.Button, { variant: 'secondary', size: 'small', disabled: i === 0, onClick: function () { moveField(i, -1); } }, __('Move up', D)),
						el(c.Button, { variant: 'secondary', size: 'small', disabled: i === fields.length - 1, onClick: function () { moveField(i, 1); } }, __('Move down', D)),
						el(c.Button, { isDestructive: true, variant: 'link', onClick: function () { removeField(i); } }, __('Remove', D))
					)
				);
			});

			return el(
				Fragment,
				null,
				el(
					InspectorControls,
					null,
					el(
						c.PanelBody,
						{ title: __('Form Settings', D), initialOpen: true },
						el(c.TextControl, {
							label: __('Form GUID (Optional)', D),
							help: __('Leave empty to use default from settings', D),
							value: a.formId,
							onChange: function (v) { set({ formId: v }); }
						}),
						el(c.TextControl, {
							label: __('Form name for analytics (optional)', D),
							help: __('Sent with the hscf_form_submit dataLayer event. Defaults to the page title.', D),
							value: a.formName,
							onChange: function (v) { set({ formName: v }); }
						}),
						el(c.TextControl, { label: __('Button Text', D), value: a.buttonText, onChange: function (v) { set({ buttonText: v }); } }),
						el(c.TextControl, {
							label: __('Redirect after success (optional)', D),
							help: __('A page on this site, e.g. /thank-you/. Leave empty to show the success message instead.', D),
							value: a.redirectUrl,
							onChange: function (v) { set({ redirectUrl: v }); }
						}),
						el(c.TextControl, { label: __('Success Message', D), value: a.successMessage, onChange: function (v) { set({ successMessage: v }); } })
					),
					el(
						c.PanelBody,
						{ title: __('Form Fields', D), initialOpen: false },
						fieldPanels,
						el(c.Button, { variant: 'primary', onClick: addField }, __('Add Field', D))
					),
					el(
						c.PanelBody,
						{ title: __('Colors', D), initialOpen: false },
						el('p', null, __('Leave the defaults to let your theme style the form.', D)),
						colorPanel(__('Primary Color', D), a.primaryColor, function (v) { set({ primaryColor: v }); }),
						colorPanel(__('Button Color', D), a.buttonColor, function (v) { set({ buttonColor: v }); }),
						colorPanel(__('Success Color', D), a.successColor, function (v) { set({ successColor: v }); }),
						colorPanel(__('Error Color', D), a.errorColor, function (v) { set({ errorColor: v }); })
					)
				),
				el(
					'div',
					blockProps,
					ServerSideRender
						? el(ServerSideRender, { block: 'qowwa-forms-for-hubspot/form', attributes: a })
						: el('p', null, __('Qowwa HubSpot Form', D))
				)
			);
		},

		save: function () {
			return null; // rendered on the server
		}
	});
})(window.wp);
