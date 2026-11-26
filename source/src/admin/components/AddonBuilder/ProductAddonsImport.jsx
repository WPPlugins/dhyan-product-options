/**
 * "From WooCommerce Product Add-Ons" tab of the Import dialog (importer plan
 * docs/plans/PRODUCT-ADDONS-IMPORTER-PLAN-2026-11.md §4, owner approval
 * 2026-11-25).
 *
 * Scan (read-only) → preview with counts and choices → import as drafts →
 * report. The screen drives the server step by step (global groups, then
 * products 50 at a time) so no request runs long.
 */
import { useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __, sprintf } from '@wordpress/i18n';
import { Button, CheckboxControl, Notice } from '@wordpress/components';

const ROUTE = '/saue/v1/importers/product-addons';

/** Products per scan/run step (ProductAddonsSource::PRODUCTS_PER_PAGE). */
export const PRODUCTS_PER_PAGE = 50;

const COUNT_KEYS = [
	'groups_created',
	'groups_skipped',
	'groups_not_imported',
	'groups_failed',
	'fields_exact',
	'fields_approx',
	'fields_no',
	'exclude_set',
];

const emptyCounts = () =>
	Object.fromEntries( COUNT_KEYS.map( ( key ) => [ key, 0 ] ) );

const addCounts = ( total, step ) => {
	COUNT_KEYS.forEach( ( key ) => {
		total[ key ] += Number( step?.[ key ] || 0 );
	} );

	return total;
};

const typeLabel = ( type ) => {
	switch ( type ) {
		case 'input_multiplier':
			return __( 'Quantity', 'dhyan-product-options' );
		case 'heading':
			return __( 'Heading', 'dhyan-product-options' );
		default:
			return type || __( 'Unknown', 'dhyan-product-options' );
	}
};

/**
 * One report line as text: "Group › Field: message (group #12)".
 *
 * @param {Object} line Report line from the REST route.
 * @return {string} Plain text.
 */
export const lineText = ( line ) => {
	const where = [ line.group, line.field ].filter( Boolean ).join( ' › ' );
	const text = where ? `${ where }: ${ line.message }` : line.message;

	if ( ! line.group_id ) {
		return text;
	}

	return `${ text } ${ sprintf(
		/* translators: %d: add-on group ID */
		__( '(group #%d)', 'dhyan-product-options' ),
		line.group_id
	) }`;
};

/**
 * The result report as plain text, for support ("Copy report").
 *
 * @param {Object} report {counts, lines}.
 * @return {string} Plain text.
 */
export const reportText = ( report ) => {
	const counts = report?.counts || {};
	const rows = [
		__(
			'Import from WooCommerce Product Add-Ons',
			'dhyan-product-options'
		),
		sprintf(
			/* translators: %d: number of add-on groups */
			__( 'Groups created as drafts: %d', 'dhyan-product-options' ),
			counts.groups_created || 0
		),
		sprintf(
			/* translators: %d: number of add-on groups */
			__( 'Already imported, skipped: %d', 'dhyan-product-options' ),
			counts.groups_skipped || 0
		),
		sprintf(
			/* translators: %d: number of add-on groups */
			__( 'Groups not imported: %d', 'dhyan-product-options' ),
			( counts.groups_not_imported || 0 ) + ( counts.groups_failed || 0 )
		),
		sprintf(
			/* translators: 1: fields imported exactly, 2: fields imported with differences, 3: fields not imported */
			__(
				'Fields: %1$d exact, %2$d with differences, %3$d not imported',
				'dhyan-product-options'
			),
			counts.fields_exact || 0,
			counts.fields_approx || 0,
			counts.fields_no || 0
		),
		sprintf(
			/* translators: %d: number of products */
			__(
				'"Exclude global add-on groups" switched on for products: %d',
				'dhyan-product-options'
			),
			counts.exclude_set || 0
		),
		'',
		...( report?.lines || [] ).map( ( line ) => `- ${ lineText( line ) }` ),
	];

	return rows.join( '\n' );
};

const copyText = async ( text ) => {
	if ( window.navigator?.clipboard?.writeText ) {
		await window.navigator.clipboard.writeText( text );
		return;
	}

	const area = document.createElement( 'textarea' );
	area.value = text;
	document.body.appendChild( area );
	area.select();
	document.ownerDocument?.execCommand?.( 'copy' );
	area.remove();
};

const ReportLines = ( { lines, onOpenGroup } ) => {
	if ( ! lines.length ) {
		return null;
	}

	return (
		<ul className="saue-pao-import__lines">
			{ lines.map( ( line, index ) => (
				<li
					key={ index }
					className={ `saue-pao-import__line is-${ line.kind }` }
				>
					<span>
						{ [ line.group, line.field ]
							.filter( Boolean )
							.join( ' › ' ) }
					</span>
					{ ': ' }
					<span>{ line.message }</span>
					{ line.group_id && onOpenGroup ? (
						<>
							{ ' ' }
							<Button
								variant="link"
								onClick={ () => onOpenGroup( line.group_id ) }
							>
								{ sprintf(
									/* translators: %d: add-on group ID */
									__(
										'Open group #%d',
										'dhyan-product-options'
									),
									line.group_id
								) }
							</Button>
						</>
					) : null }
				</li>
			) ) }
		</ul>
	);
};

const ProductAddonsImport = ( { onGroupsChanged, onOpenGroup } ) => {
	const [ phase, setPhase ] = useState( 'intro' );
	const [ progress, setProgress ] = useState( null );
	const [ scan, setScan ] = useState( null );
	const [ ticked, setTicked ] = useState( [] );
	const [ setExclude, setSetExclude ] = useState( true );
	const [ result, setResult ] = useState( null );
	const [ error, setError ] = useState( null );
	const [ copied, setCopied ] = useState( false );

	const runScan = async () => {
		setPhase( 'scanning' );
		setError( null );
		setProgress( null );

		try {
			const globals = await apiFetch( {
				path: `${ ROUTE }/scan?part=globals`,
			} );
			const items = [ ...( globals.items || [] ) ];
			const excludes = [];
			const counts = addCounts( emptyCounts(), globals.counts );
			let page = 1;
			let totalPages = 1;

			do {
				const step = await apiFetch( {
					path: `${ ROUTE }/scan?part=products&page=${ page }`,
				} );

				items.push( ...( step.items || [] ) );
				excludes.push( ...( step.excludes || [] ) );
				addCounts( counts, step.counts );
				totalPages = Number( step.total_pages || 1 );
				setProgress( {
					done: Math.min(
						page * PRODUCTS_PER_PAGE,
						Number( step.total || 0 )
					),
					total: Number( step.total || 0 ),
				} );
				page++;
			} while ( page <= totalPages );

			setScan( {
				items,
				excludes,
				counts,
				lastReport: globals.last_report || null,
			} );
			setTicked( [] );
			setSetExclude( true );
			setPhase( 'preview' );
		} catch ( scanError ) {
			setError(
				scanError?.message ||
					__(
						'The scan failed. Nothing was changed.',
						'dhyan-product-options'
					)
			);
			setPhase( 'intro' );
		}
	};

	const runImport = async () => {
		setPhase( 'importing' );
		setError( null );
		setProgress( null );

		const total = { counts: emptyCounts(), lines: [] };

		try {
			const first = await apiFetch( {
				path: `${ ROUTE }/run`,
				method: 'POST',
				data: { part: 'globals', all_products: ticked },
			} );

			addCounts( total.counts, first.counts );
			total.lines.push( ...( first.lines || [] ) );

			let page = 1;
			let totalPages = 1;

			do {
				const step = await apiFetch( {
					path: `${ ROUTE }/run`,
					method: 'POST',
					data: { part: 'products', page, set_exclude: setExclude },
				} );

				addCounts( total.counts, step.counts );
				total.lines.push( ...( step.lines || [] ) );
				totalPages = Number( step.total_pages || 1 );
				setProgress( {
					done: Math.min( page, totalPages ),
					total: totalPages,
				} );
				page++;
			} while ( page <= totalPages );
		} catch ( runError ) {
			setError(
				sprintf(
					/* translators: %s: error message */
					__(
						'The import stopped: %s Groups already created are kept; run the import again to finish the rest.',
						'dhyan-product-options'
					),
					runError?.message || ''
				)
			);
		}

		setResult( total );
		setPhase( 'done' );
		onGroupsChanged?.();
	};

	const copyReport = async ( report ) => {
		try {
			await copyText( reportText( report ) );
			setCopied( true );
		} catch {
			setCopied( false );
		}
	};

	if ( phase === 'intro' || phase === 'scanning' ) {
		const progressText =
			progress && progress.total > 0
				? sprintf(
						/* translators: 1: products read so far, 2: products in the store */
						__(
							'Reading products %1$d of %2$d',
							'dhyan-product-options'
						),
						progress.done,
						progress.total
				  )
				: __(
						'Reading global add-on groups…',
						'dhyan-product-options'
				  );

		return (
			<div className="saue-pao-import">
				<p className="text-sm text-muted">
					{ __(
						'Copy your add-ons from WooCommerce Product Add-Ons into Dhyan Product Options. The scan only reads; you see what will and will not carry over before anything is saved. Product Add-Ons is not changed, and every imported group is a draft.',
						'dhyan-product-options'
					) }
				</p>
				{ error && (
					<Notice status="error" isDismissible={ false }>
						{ error }
					</Notice>
				) }
				{ phase === 'scanning' && (
					<p className="saue-pao-import__progress" role="status">
						{ progressText }
					</p>
				) }
				<div className="saue-import-modal__footer">
					<Button
						variant="primary"
						isBusy={ phase === 'scanning' }
						disabled={ phase === 'scanning' }
						onClick={ runScan }
					>
						{ __(
							'Scan Product Add-Ons',
							'dhyan-product-options'
						) }
					</Button>
				</div>
			</div>
		);
	}

	if ( phase === 'preview' || phase === 'importing' ) {
		const { items, excludes, counts, lastReport } = scan;
		const globals = items.filter( ( item ) => item.kind === 'global' );
		const products = items.filter( ( item ) => item.kind === 'product' );
		const allProducts = items.filter(
			( item ) => item.all_products && ! item.existing && item.importable
		);
		const excludeCount = excludes.filter(
			( exclude ) => ! exclude.already_on
		).length;
		const lines = [
			...items.flatMap( ( item ) => item.lines || [] ),
			...excludes.flatMap( ( exclude ) => exclude.lines || [] ),
		];
		const notImported = {};

		items
			.filter( ( item ) => ! item.existing )
			.forEach( ( item ) => {
				Object.entries( item.not_imported || {} ).forEach(
					( [ type, count ] ) => {
						notImported[ type ] =
							( notImported[ type ] || 0 ) + count;
					}
				);
			} );

		const notImportedText = Object.entries( notImported )
			.map( ( [ type, count ] ) =>
				sprintf(
					/* translators: 1: field type name, 2: number of fields */
					__( '%1$s: %2$d not imported', 'dhyan-product-options' ),
					typeLabel( type ),
					count
				)
			)
			.join( '; ' );

		const globalsText = sprintf(
			/* translators: 1: number of global groups, 2: groups limited to categories, 3: groups for all products */
			__(
				'%1$d (%2$d for categories, %3$d for all products)',
				'dhyan-product-options'
			),
			globals.length,
			globals.filter( ( item ) => ! item.all_products ).length,
			globals.filter( ( item ) => item.all_products ).length
		);

		const fieldsText = sprintf(
			/* translators: 1: fields imported exactly, 2: fields imported with differences, 3: fields not imported */
			__(
				'%1$d exact, %2$d with differences, %3$d not imported',
				'dhyan-product-options'
			),
			counts.fields_exact,
			counts.fields_approx,
			counts.fields_no
		);

		const allProductsNote = sprintf(
			/* translators: %d: number of add-on groups */
			__(
				'%d groups apply to all products in Product Add-Ons. Tick each one you want on all products; the others are imported without a place to show.',
				'dhyan-product-options'
			),
			allProducts.length
		);

		const excludeLabel = sprintf(
			/* translators: %d: number of products */
			__(
				'Switch on "Exclude global add-on groups" for %d products that had "Use Global Add-Ons?" unticked',
				'dhyan-product-options'
			),
			excludeCount
		);

		const importLabel = sprintf(
			/* translators: %d: number of add-on groups */
			__( 'Import %d groups as drafts', 'dhyan-product-options' ),
			counts.groups_created
		);

		const progressText = progress
			? sprintf(
					/* translators: 1: import steps done, 2: import steps in total */
					__(
						'Importing… step %1$d of %2$d',
						'dhyan-product-options'
					),
					progress.done,
					progress.total
			  )
			: __( 'Importing global add-on groups…', 'dhyan-product-options' );

		const busy = phase === 'importing';

		return (
			<div className="saue-pao-import">
				<Notice status="warning" isDismissible={ false }>
					{ __(
						'While WooCommerce Product Add-Ons is active, its fields keep showing on your product pages. Imported groups stay drafts. Switch Product Add-Ons off before making them live, or shoppers will see both.',
						'dhyan-product-options'
					) }
				</Notice>

				<dl className="saue-pao-import__summary">
					<dt>{ __( 'Global groups', 'dhyan-product-options' ) }</dt>
					<dd>{ globalsText }</dd>
					<dt>
						{ __(
							'Products with their own add-ons',
							'dhyan-product-options'
						) }
					</dt>
					<dd>{ products.length }</dd>
					<dt>
						{ __( 'Groups to create', 'dhyan-product-options' ) }
					</dt>
					<dd data-count="groups_created">
						{ counts.groups_created }
					</dd>
					<dt>{ __( 'Fields', 'dhyan-product-options' ) }</dt>
					<dd data-count="fields">{ fieldsText }</dd>
					{ notImportedText && (
						<>
							<dt>
								{ __(
									'Not imported by type',
									'dhyan-product-options'
								) }
							</dt>
							<dd>{ notImportedText }</dd>
						</>
					) }
					<dt>
						{ __(
							'Already imported, skipped',
							'dhyan-product-options'
						) }
					</dt>
					<dd data-count="groups_skipped">
						{ counts.groups_skipped }
					</dd>
				</dl>

				{ allProducts.length > 0 && (
					<fieldset className="saue-pao-import__choices">
						<legend>{ allProductsNote }</legend>
						{ allProducts.map( ( item ) => (
							<CheckboxControl
								__nextHasNoMarginBottom
								key={ item.source }
								label={ sprintf(
									/* translators: %s: add-on group name */
									__(
										'Show "%s" on all products, as in Product Add-Ons',
										'dhyan-product-options'
									),
									item.name
								) }
								checked={ ticked.includes( item.source_id ) }
								disabled={ busy }
								onChange={ ( checked ) =>
									setTicked( ( current ) =>
										checked
											? [ ...current, item.source_id ]
											: current.filter(
													( id ) =>
														id !== item.source_id
											  )
									)
								}
							/>
						) ) }
					</fieldset>
				) }

				{ excludeCount > 0 && (
					<CheckboxControl
						__nextHasNoMarginBottom
						label={ excludeLabel }
						help={ __(
							'Our setting hides only groups shown on all products. Groups for categories still show on these products.',
							'dhyan-product-options'
						) }
						checked={ setExclude }
						disabled={ busy }
						onChange={ setSetExclude }
					/>
				) }

				{ lines.length > 0 && (
					<details
						className="saue-pao-import__details"
						open={ lines.length <= 20 }
					>
						<summary>
							{ sprintf(
								/* translators: %d: number of report lines */
								__(
									'What will differ or not carry over (%d)',
									'dhyan-product-options'
								),
								lines.length
							) }
						</summary>
						<ReportLines lines={ lines } />
					</details>
				) }

				{ lastReport && (
					<p className="text-sm text-muted">
						{ __(
							'An earlier import from Product Add-Ons ran on this store.',
							'dhyan-product-options'
						) }{ ' ' }
						<Button
							variant="link"
							onClick={ () => copyReport( lastReport ) }
						>
							{ __(
								'Copy the last report',
								'dhyan-product-options'
							) }
						</Button>
					</p>
				) }

				{ busy && (
					<p className="saue-pao-import__progress" role="status">
						{ progressText }
					</p>
				) }

				<div className="saue-import-modal__footer">
					<Button
						variant="primary"
						isBusy={ busy }
						disabled={ busy || counts.groups_created === 0 }
						onClick={ runImport }
					>
						{ importLabel }
					</Button>
					<Button
						variant="secondary"
						disabled={ busy }
						onClick={ runScan }
					>
						{ __( 'Scan again', 'dhyan-product-options' ) }
					</Button>
				</div>
			</div>
		);
	}

	// Done: the result report (plan §4.6).
	const counts = result?.counts || emptyCounts();
	const summary = sprintf(
		/* translators: 1: groups created, 2: groups skipped, 3: groups not imported */
		__(
			'Created %1$d draft groups. Skipped %2$d already imported. Not imported: %3$d.',
			'dhyan-product-options'
		),
		counts.groups_created,
		counts.groups_skipped,
		counts.groups_not_imported + counts.groups_failed
	);
	const fieldsSummary = sprintf(
		/* translators: 1: fields imported exactly, 2: fields imported with differences, 3: fields not imported */
		__(
			'Fields: %1$d exact, %2$d with differences, %3$d not imported.',
			'dhyan-product-options'
		),
		counts.fields_exact,
		counts.fields_approx,
		counts.fields_no
	);
	const excludeSummary = sprintf(
		/* translators: %d: number of products */
		__(
			'"Exclude global add-on groups" switched on for %d products.',
			'dhyan-product-options'
		),
		counts.exclude_set
	);

	return (
		<div className="saue-pao-import">
			{ error && (
				<Notice status="error" isDismissible={ false }>
					{ error }
				</Notice>
			) }
			<p className="saue-pao-import__result" data-count="result">
				{ summary }
			</p>
			<p>{ fieldsSummary }</p>
			{ counts.exclude_set > 0 && <p>{ excludeSummary }</p> }

			<h3 className="saue-pao-import__heading">
				{ __( 'Next steps', 'dhyan-product-options' ) }
			</h3>
			<ol className="saue-pao-import__steps">
				<li>
					{ __(
						'Open each draft group and check its fields, prices and where it shows.',
						'dhyan-product-options'
					) }
				</li>
				<li>
					{ __(
						'Switch WooCommerce Product Add-Ons off.',
						'dhyan-product-options'
					) }
				</li>
				<li>
					{ __(
						'Make the groups live. A group for all products asks you to confirm first.',
						'dhyan-product-options'
					) }
				</li>
			</ol>

			<ReportLines
				lines={ result?.lines || [] }
				onOpenGroup={ onOpenGroup }
			/>

			<div className="saue-import-modal__footer">
				<Button
					variant="secondary"
					onClick={ () => copyReport( result ) }
				>
					{ copied
						? __( 'Report copied', 'dhyan-product-options' )
						: __( 'Copy report', 'dhyan-product-options' ) }
				</Button>
			</div>
		</div>
	);
};

export default ProductAddonsImport;
