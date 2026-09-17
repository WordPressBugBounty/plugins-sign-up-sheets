/**
 * Retrieves the translation of text.
 *
 * @see https://developer.wordpress.org/block-editor/packages/packages-i18n/
 */
import {__} from '@wordpress/i18n';
import {useBlockProps, InspectorControls, BlockControls} from '@wordpress/block-editor';
import {PanelBody, TextControl, ToggleControl, Placeholder, Notice, ToolbarGroup, ToolbarButton} from '@wordpress/components';
import {useSelect} from '@wordpress/data';

/**
 * Lets webpack process CSS, SASS or SCSS files referenced in JavaScript files.
 * Those files can contain any CSS code that gets applied to the editor.
 *
 * @see https://www.npmjs.com/package/@wordpress/scripts#using-css
 */
import './editor.scss';

const fdsusIcon = wp.element.createElement(
    'svg',
    {width: 24, height: 24},
    wp.element.createElement('path', {d: " M 8.11 20 C 7.288 19.778 6.027 21.278 5.041 22.056 C 6.301 23 7.781 23.667 9.315 24 L 9.315 23.944 C 9.205 22.5 9.918 20.5 8.11 20 Z  M 0 12.167 C 0 15.389 1.26 18.333 3.288 20.5 C 5.151 18 7.288 15.944 10.411 14.778 C 11.836 14.278 13.096 12.833 14.082 11.5 C 15.671 9.222 16.986 6.722 18.411 4.333 C 19.342 3.611 20.274 4.833 19.671 6.056 C 19.178 7.333 18.795 8.611 18.192 9.833 C 16.438 13.111 15.562 16.556 15.89 20.222 C 16 21.667 16.274 22.944 15.781 23.722 C 20.548 22.111 24 17.556 24 12.167 C 24 5.444 18.63 0 12 0 C 5.37 0 0 5.444 0 12.167 Z  M 5.808 11.167 C 5.918 9.389 7.288 8.111 8.932 8.222 C 10.521 8.333 11.89 9.833 11.781 11.444 C 11.726 13.111 10.247 14.444 8.603 14.333 C 6.904 14.278 5.753 12.889 5.808 11.167 Z "})
);

/**
 * The edit function describes the structure of your block in the context of the
 * editor. This represents what the editor will render when the block is used.
 *
 * @see https://developer.wordpress.org/block-editor/developers/block-api/block-edit-save/#edit
 *
 * @return {WPElement} Element to render.
 */
export default function Edit({attributes, isSelected, setAttributes}) {
    const blockProps = useBlockProps();

    // Derive display mode: explicit attribute takes priority, then infer from id for backward compat.
    // Existing blocks with no mode set will behave identically to before.
    const isListingMode = attributes.mode ? attributes.mode === 'list' : !attributes.id;
    const isPro = document.body.classList.contains('fdsus-is-pro');

    const {sheetPost, sheetResolved} = useSelect((select) => {
        if (isListingMode || !attributes.id) return {sheetPost: undefined, sheetResolved: false};
        const id = parseInt(attributes.id, 10);
        const record = select('core').getEntityRecord('postType', 'dlssus_sheet', id);
        const resolved = select('core').hasFinishedResolution('getEntityRecord', ['postType', 'dlssus_sheet', id]);
        return {sheetPost: record, sheetResolved: resolved};
    }, [isListingMode, attributes.id]);

    // true only after the fetch has completed and returned nothing
    const sheetNotFound = !isListingMode && !!attributes.id && sheetResolved && !sheetPost;

    const {categoryTerm, categoryResolved} = useSelect((select) => {
        if (!isPro || !attributes.categorySlug) {
            return {categoryTerm: null, categoryResolved: false};
        }
        const terms = select('core').getEntityRecords('taxonomy', 'dlssus_sheet_category', {slug: attributes.categorySlug, per_page: 1});
        return {
            categoryTerm: terms?.[0] ?? null,
            categoryResolved: terms !== undefined,
        };
    }, [isPro, attributes.categorySlug]);

    // true only after the fetch has resolved and returned no matching term (Pro only)
    const categoryNotFound = isPro && !!attributes.categorySlug && categoryResolved && !categoryTerm;

    const sheetTitle = sheetPost?.title?.rendered ?? null;
    const sheetDescription = sheetPost?.excerpt?.rendered?.replace(/<[^>]+>/g, '').trim()
        || sheetPost?.content?.rendered?.replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim().slice(0, 150)
        || null;

    const previewTitle = isListingMode
        ? (isPro && attributes.hasListTitleIsCategory && categoryTerm
            ? categoryTerm.name
            : (attributes.listTitle || __('Current Sign-up Sheets', 'sign-up-sheets')))
        : (sheetTitle || null);

    const previewDesc = isListingMode ? null : (sheetDescription || null);

    return (
        <>
            <BlockControls>
                <ToolbarGroup>
                    <ToolbarButton
                        isPressed={isListingMode}
                        icon="list-view"
                        label={__('Sheet Listing', 'sign-up-sheets')}
                        onClick={() => setAttributes({mode: 'list'})}
                    />
                    <ToolbarButton
                        isPressed={!isListingMode}
                        icon="media-document"
                        label={__('Single Sheet', 'sign-up-sheets')}
                        onClick={() => setAttributes({mode: 'single'})}
                    />
                </ToolbarGroup>
            </BlockControls>

            <InspectorControls>
                {isListingMode ? (
                    <>
                        <PanelBody title={__('Listing Settings', 'sign-up-sheets')} initialOpen={true}>
                            <TextControl
                                label={__('List Title', 'sign-up-sheets')}
                                value={attributes.listTitle ?? ''}
                                help={__('Override the default title. Leave blank to use "Current Sign-up Sheets".', 'sign-up-sheets')}
                                onChange={(val) => setAttributes({listTitle: val})}
                            />
                        </PanelBody>
                        <PanelBody title={__('Category', 'sign-up-sheets')} initialOpen={false}>
                            <TextControl
                                label={__('Category Slug', 'sign-up-sheets')}
                                value={attributes.categorySlug ?? ''}
                                help={__('Display only sheets within a specific category. Requires Sign-up Sheets Pro.', 'sign-up-sheets')}
                                onChange={(val) => setAttributes({categorySlug: val})}
                                className="fdsus-pro-field"
                                disabled={!isPro}
                            />
                            <ToggleControl
                                label={__('Use Category as List Title', 'sign-up-sheets')}
                                help={
                                    attributes.hasListTitleIsCategory
                                        ? __('Category name is used as the list title.', 'sign-up-sheets')
                                        : __('Uses the List Title setting instead. Requires Sign-up Sheets Pro.', 'sign-up-sheets')
                                }
                                checked={attributes.hasListTitleIsCategory}
                                onChange={() => setAttributes({hasListTitleIsCategory: !attributes.hasListTitleIsCategory})}
                                className="fdsus-pro-field"
                                disabled={!isPro}
                            />
                        </PanelBody>
                    </>
                ) : (
                    <PanelBody title={__('Sheet Settings', 'sign-up-sheets')} initialOpen={true}>
                        <TextControl
                            label={__('Sheet ID', 'sign-up-sheets')}
                            value={attributes.id ?? ''}
                            type="number"
                            help={__('Enter the ID of the sheet to display.', 'sign-up-sheets')}
                            onChange={(val) => setAttributes({id: val})}
                        />
                    </PanelBody>
                )}
            </InspectorControls>

            <div {...blockProps}>
                {isListingMode ? (
                    <div className="fdsus-block-preview">
                        {categoryNotFound ? (
                            <Notice status="warning" isDismissible={false} className="fdsus-block-preview__notice">
                                {__('No category found with this slug. The default title will be used. Please check the Category Slug in the block settings panel.', 'sign-up-sheets')}
                            </Notice>
                        ) : isSelected && (
                            <Notice status="info" isDismissible={false} className="fdsus-block-preview__notice">
                                {__('Displaying a sheet list. To show a specific sheet, enter a Sheet ID in the block settings panel.', 'sign-up-sheets')}
                            </Notice>
                        )}
                        <h2 className="fdsus-block-preview__title"
                            dangerouslySetInnerHTML={{__html: previewTitle}}
                        />
                        <table className="fdsus-block-preview__table">
                            <thead>
                                <tr>
                                    <th>{__('Title', 'sign-up-sheets')}</th>
                                    <th>{__('Date', 'sign-up-sheets')}</th>
                                    <th>{__('Open Spots', 'sign-up-sheets')}</th>
                                    <th>&nbsp;</th>
                                </tr>
                            </thead>
                            <tbody>
                                {[1, 2, 3].map((i) => (
                                    <tr key={i}>
                                        <td><div className="fdsus-skeleton__bar fdsus-skeleton__bar--title" /></td>
                                        <td><div className="fdsus-skeleton__bar fdsus-skeleton__bar--date" /></td>
                                        <td><div className="fdsus-skeleton__bar fdsus-skeleton__bar--spots" /></td>
                                        <td><div className="fdsus-skeleton__bar fdsus-skeleton__bar--action" /></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                ) : attributes.id ? (
                    <div className="fdsus-block-preview">
                        {sheetNotFound ? (
                            <Notice status="warning" isDismissible={false} className="fdsus-block-preview__notice">
                                {__('No sheet found with this ID. Please check the Sheet ID in the block settings panel.', 'sign-up-sheets')}
                            </Notice>
                        ) : isSelected && (
                            <Notice status="info" isDismissible={false} className="fdsus-block-preview__notice">
                                {__('Displaying a single sheet. Change the Sheet ID in the block settings panel.', 'sign-up-sheets')}
                            </Notice>
                        )}
                        {!sheetNotFound && (
                            <>
                                {previewTitle && (
                                    <h2 className="fdsus-block-preview__title"
                                        dangerouslySetInnerHTML={{__html: previewTitle}}
                                    />
                                )}
                                {previewDesc && (
                                    <p className="fdsus-block-preview__desc">{previewDesc}</p>
                                )}
                                <table className="fdsus-block-preview__table">
                                    <thead>
                                        <tr>
                                            <th>{__('Task', 'sign-up-sheets')}</th>
                                            <th>{__('Spots', 'sign-up-sheets')}</th>
                                            <th>{__('Sign Up', 'sign-up-sheets')}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {[1, 2, 3].map((i) => (
                                            <tr key={i}>
                                                <td><div className="fdsus-skeleton__bar fdsus-skeleton__bar--task" /></td>
                                                <td><div className="fdsus-skeleton__bar fdsus-skeleton__bar--spots" /></td>
                                                <td><div className="fdsus-skeleton__bar fdsus-skeleton__bar--action" /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </>
                        )}
                    </div>
                ) : (
                    <Placeholder
                        icon={fdsusIcon}
                        label={__('Sign-up Sheets', 'sign-up-sheets')}
                        instructions={__('Enter a Sheet ID in the block settings panel to display a specific sheet.', 'sign-up-sheets')}
                    />
                )}
            </div>
        </>
    );
}
