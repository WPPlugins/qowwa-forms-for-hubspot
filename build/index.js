/**
 * Qowwa Forms for HubSpot — block editor script
 */
(function(wp) {
    const { registerBlockType } = wp.blocks;
    const { InspectorControls } = wp.blockEditor;
    const { PanelBody, TextControl, ColorPicker, ToggleControl, Button } = wp.components;
    const { Fragment } = wp.element;
    const { __ } = wp.i18n;
    
    const hscfFormBlock = {
        title: __('Qowwa HubSpot Form', 'qowwa-forms-for-hubspot'),
        description: __('A customizable form that submits to HubSpot CRM', 'qowwa-forms-for-hubspot'),
        icon: 'email',
        category: 'common',
        keywords: ['hubspot', 'form', 'contact', 'crm'],
        
        attributes: {
            formId: {
                type: 'string',
                default: ''
            },
            primaryColor: {
                type: 'string',
                default: '#0066cc'
            },
            buttonColor: {
                type: 'string',
                default: '#0066cc'
            },
            successColor: {
                type: 'string',
                default: '#28a745'
            },
            errorColor: {
                type: 'string',
                default: '#dc3545'
            },
            fields: {
                type: 'array',
                default: [
                    { name: 'firstname', label: 'First Name', type: 'text', required: true },
                    { name: 'lastname', label: 'Last Name', type: 'text', required: true },
                    { name: 'email', label: 'Email', type: 'email', required: true },
                    { name: 'message', label: 'Message', type: 'textarea', required: false }
                ]
            },
            buttonText: {
                type: 'string',
                default: 'Submit'
            },
            successMessage: {
                type: 'string',
                default: 'Thank you! Your form has been submitted successfully.'
            }
        },
        
        edit: function(props) {
            const { attributes, setAttributes } = props;
            const { 
                formId, 
                primaryColor, 
                buttonColor, 
                successColor, 
                errorColor,
                fields,
                buttonText,
                successMessage
            } = attributes;
            
            const updateField = (index, key, value) => {
                const newFields = [...fields];
                newFields[index][key] = value;
                setAttributes({ fields: newFields });
            };
            
            const addField = () => {
                const newFields = [...fields, { 
                    name: 'field_' + Date.now(), 
                    label: 'New Field', 
                    type: 'text', 
                    required: false 
                }];
                setAttributes({ fields: newFields });
            };
            
            const removeField = (index) => {
                const newFields = fields.filter((_, i) => i !== index);
                setAttributes({ fields: newFields });
            };
            
            return (
                <Fragment>
                    <InspectorControls>
                        <PanelBody title={__('Form Settings', 'qowwa-forms-for-hubspot')} initialOpen={true}>
                            <TextControl
                                label={__('Form GUID (Optional)', 'qowwa-forms-for-hubspot')}
                                help={__('Leave empty to use default from settings', 'qowwa-forms-for-hubspot')}
                                value={formId}
                                onChange={(value) => setAttributes({ formId: value })}
                            />
                            
                            <TextControl
                                label={__('Button Text', 'qowwa-forms-for-hubspot')}
                                value={buttonText}
                                onChange={(value) => setAttributes({ buttonText: value })}
                            />
                            
                            <TextControl
                                label={__('Success Message', 'qowwa-forms-for-hubspot')}
                                value={successMessage}
                                onChange={(value) => setAttributes({ successMessage: value })}
                            />
                        </PanelBody>
                        
                        <PanelBody title={__('Colors', 'qowwa-forms-for-hubspot')} initialOpen={false}>
                            <p><strong>{__('Primary Color', 'qowwa-forms-for-hubspot')}</strong></p>
                            <ColorPicker
                                color={primaryColor}
                                onChangeComplete={(value) => setAttributes({ primaryColor: value.hex })}
                            />
                            
                            <p><strong>{__('Button Color', 'qowwa-forms-for-hubspot')}</strong></p>
                            <ColorPicker
                                color={buttonColor}
                                onChangeComplete={(value) => setAttributes({ buttonColor: value.hex })}
                            />
                            
                            <p><strong>{__('Success Color', 'qowwa-forms-for-hubspot')}</strong></p>
                            <ColorPicker
                                color={successColor}
                                onChangeComplete={(value) => setAttributes({ successColor: value.hex })}
                            />
                            
                            <p><strong>{__('Error Color', 'qowwa-forms-for-hubspot')}</strong></p>
                            <ColorPicker
                                color={errorColor}
                                onChangeComplete={(value) => setAttributes({ errorColor: value.hex })}
                            />
                        </PanelBody>
                        
                        <PanelBody title={__('Form Fields', 'qowwa-forms-for-hubspot')} initialOpen={false}>
                            {fields.map((field, index) => (
                                <div key={index} style={{ marginBottom: '20px', padding: '15px', background: '#f0f0f0', borderRadius: '4px' }}>
                                    <TextControl
                                        label={__('Field Name', 'qowwa-forms-for-hubspot')}
                                        value={field.name}
                                        onChange={(value) => updateField(index, 'name', value)}
                                    />
                                    
                                    <TextControl
                                        label={__('Field Label', 'qowwa-forms-for-hubspot')}
                                        value={field.label}
                                        onChange={(value) => updateField(index, 'label', value)}
                                    />
                                    
                                    <TextControl
                                        label={__('Field Type', 'qowwa-forms-for-hubspot')}
                                        value={field.type}
                                        onChange={(value) => updateField(index, 'type', value)}
                                        help={__('text, email, tel, url, textarea', 'qowwa-forms-for-hubspot')}
                                    />
                                    
                                    <ToggleControl
                                        label={__('Required', 'qowwa-forms-for-hubspot')}
                                        checked={field.required}
                                        onChange={(value) => updateField(index, 'required', value)}
                                    />
                                    
                                    <Button
                                        isDestructive
                                        onClick={() => removeField(index)}
                                    >
                                        {__('Remove Field', 'qowwa-forms-for-hubspot')}
                                    </Button>
                                </div>
                            ))}
                            
                            <Button isPrimary onClick={addField}>
                                {__('Add Field', 'qowwa-forms-for-hubspot')}
                            </Button>
                        </PanelBody>
                    </InspectorControls>
                    
                    <div className="hscf-form-wrapper" style={{
                        '--hscf-primary': primaryColor,
                        '--hscf-button': buttonColor
                    }}>
                        <div style={{ padding: '20px', border: '2px dashed #ddd', background: '#f9f9f9' }}>
                            <h3 style={{ marginTop: 0, color: primaryColor }}>
                                {__('Qowwa HubSpot Form Preview', 'qowwa-forms-for-hubspot')}
                            </h3>
                            
                            {fields.map((field, index) => (
                                <div key={index} style={{ marginBottom: '15px' }}>
                                    <label style={{ display: 'block', marginBottom: '5px', fontWeight: 600, color: primaryColor }}>
                                        {field.label}
                                        {field.required && <span style={{ color: '#dc3545' }}> *</span>}
                                    </label>
                                    
                                    {field.type === 'textarea' ? (
                                        <textarea 
                                            style={{ width: '100%', padding: '8px', border: '2px solid #ddd', borderRadius: '4px' }}
                                            rows="4"
                                            disabled
                                        />
                                    ) : (
                                        <input 
                                            type={field.type}
                                            style={{ width: '100%', padding: '8px', border: '2px solid #ddd', borderRadius: '4px' }}
                                            disabled
                                        />
                                    )}
                                </div>
                            ))}
                            
                            <button 
                                style={{ 
                                    width: '100%', 
                                    padding: '12px', 
                                    backgroundColor: buttonColor, 
                                    color: '#fff', 
                                    border: 'none', 
                                    borderRadius: '4px',
                                    fontWeight: 600,
                                    cursor: 'not-allowed'
                                }}
                                disabled
                            >
                                {buttonText}
                            </button>
                            
                            <p style={{ marginTop: '10px', fontSize: '12px', color: '#666', fontStyle: 'italic' }}>
                                {__('This is a preview. The form will be functional on the frontend.', 'qowwa-forms-for-hubspot')}
                            </p>
                        </div>
                    </div>
                </Fragment>
            );
        },
        
        save: function() {
            // Server-side rendering
            return null;
        }
    };
    registerBlockType('qowwa-forms-for-hubspot/form', hscfFormBlock);
})(window.wp);
