#!/usr/bin/env node
/*
 * Exercise make provision without WordPress. Only the language may fail.
 */

import { spawnSync } from 'node:child_process';
import { chmodSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = resolve( dirname( fileURLToPath( import.meta.url ) ), '..' );

/**
 * Para con un mensaje que dice qué se esperaba.
 *
 * @param {boolean} ok      Whether the expectation held.
 * @param {string}  message What was expected.
 * @param {string}  detail  What happened instead.
 */
function expect( ok, message, detail = '' ) {
	if ( ok ) {
		return;
	}
	console.error( `check-provision: ${ message }` );
	if ( detail ) {
		console.error( detail );
	}
	process.exit( 1 );
}

/*
 * Paso a paso, el target `provision` del Makefile. Si allí cambia el orden o el
 * número de pasos, esta lista tiene que cambiar con él: es justo lo que hace
 * que la comprobación sirva de algo.
 */
const STEPS = [
	'language core',
	'bundle',
	'sync-snippets',
	'check-snippets',
	'provision-roles.php',
	'seed-demo.php',
];

const workdir = mkdtempSync( join( tmpdir(), 'pse-provision-' ) );

try {
	const stub = join( workdir, 'command' );
	const trace = join( workdir, 'trace' );

	// Exercise recursive make and fail one CLI or wp-env command at a time.
	writeFileSync(
		stub,
		'#!/bin/sh\n' +
			'echo "$*" >> "$PSE_PROVISION_TRACE"\n' +
			'[ -z "$PSE_FAIL_STEP" ] && exit 0\n' +
			'case "$*" in *"$PSE_FAIL_STEP"*) exit 1;; esac\n' +
			'exit 0\n'
	);
	chmodSync( stub, 0o700 );

	for ( const failing of [ '', ...STEPS ] ) {
		writeFileSync( trace, '' );

		const run = spawnSync( 'make', [ 'provision', `WP_ENV=${ stub }`, `SNIPPET_APP=${ stub }` ], {
			cwd: ROOT,
			encoding: 'utf8',
			env: { ...process.env, PSE_FAIL_STEP: failing, PSE_PROVISION_TRACE: trace },
		} );

		const calls = readFileSync( trace, 'utf8' ).split( '\n' ).filter( Boolean );
		// El idioma es el único paso opcional: si falla, avisa y sigue.
		const optional = '' === failing || 'language core' === failing;
		const output = ( run.stdout || '' ) + ( run.stderr || '' );

		expect(
			( 0 === run.status ) === optional,
			`fallando «${ failing || 'nada' }», la provisión ${ optional ? 'tenía que seguir' : 'tenía que pararse' }`,
			output
		);

		const expected = optional ? STEPS : STEPS.slice( 0, STEPS.indexOf( failing ) + 1 );
		expect(
			calls.length === expected.length,
			`fallando «${ failing || 'nada' }» se esperaban ${ expected.length } pasos y se dieron ${ calls.length }`,
			calls.join( '\n' )
		);
		expect(
			expected.every( ( step, i ) => calls[ i ].includes( step ) ),
			`fallando «${ failing || 'nada' }», los pasos no salieron en el orden del Makefile`,
			calls.join( '\n' )
		);

		if ( 'language core' === failing ) {
			expect( output.includes( 'AVISO:' ), 'el idioma falla en silencio: tenía que avisar', output );
		}
	}

	// In Playground each runPHP is a separate WordPress request too.
	for ( const file of [ 'blueprint.json', 'blueprint-local.json' ] ) {
		const blueprint = JSON.parse( readFileSync( join( ROOT, file ), 'utf8' ) );
		const requests = blueprint.steps.filter( ( step ) => 'runPHP' === step.step );
		const expected = [ 'Sync::run(', 'Check::run(', ...STEPS.slice( 4 ) ];
		expect(
			requests.length === expected.length &&
				expected.every( ( step, index ) => requests[ index ].code.includes( step ) ),
			`${ file } no sincroniza, comprueba y provisiona en el orden esperado`
		);
	}
	console.log( `Provisión verificada en los dos blueprints y en los ${ STEPS.length } pasos de make. Solo el idioma es opcional.` );

} finally {
	rmSync( workdir, { recursive: true, force: true } );
}
