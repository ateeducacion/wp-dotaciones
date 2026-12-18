/**
 * Runs only from the default branch. The artifact has already been checked
 * by check-capturas-artifact.mjs and never supplies an executable or a URL.
 */
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const { readFileSync } = require( 'node:fs' );
const { join } = require( 'node:path' );

const START = '<!-- dot-capturas:inicio -->';
const END = '<!-- dot-capturas:fin -->';

/** Keep Markdown, HTML, mentions and replacement patterns out of labels. */
function label( text ) {
    return text.replace( /[^\p{L}\p{N} ¡¿.!?,]/gu, ch => `&#${ ch.codePointAt( 0 ) };` );
}

/** Only the trusted workflow supplies the repository, PR number and run ID. */
function render( shots, pr, context ) {
    const run = context.payload.workflow_run;
    const repo = `${ context.repo.owner }/${ context.repo.repo }`;
    const base = `https://raw.githubusercontent.com/${ repo }/capturas/pr-${ pr.number }/`;
    const report = `${ context.serverUrl }/${ repo }/actions/runs/${ run.id }`;
    const scenes = new Map();
    for ( const shot of shots ) {
        const key = JSON.stringify( [ shot.chapter, shot.title ] );
        if ( ! scenes.has( key ) ) {
            scenes.set( key, { ...shot, shots: [] } );
        }
        scenes.get( key ).shots.push( shot );
    }
    const failed = shots.filter( shot => ! shot.ok ).length;
    let gallery = `## Capturas — \`${ run.head_sha.slice( 0, 7 ) }\`\n\n`;
    gallery += `${ shots.length } capturas de ${ scenes.size } pantallas. `;
    if ( run.conclusion === 'failure' ) {
        gallery += '**La ejecución de captura falló.** ';
    }
    if ( failed ) {
        gallery += `**${ failed } sin completar** (abiertas abajo). `;
    } else if ( run.conclusion === 'success' ) {
        gallery += 'Todas completadas. ';
    }
    gallery += `El informe HTML está en el artefacto \`capturas\` de [esta ejecución](${ report }).\n`;
    let chapter;
    for ( const scene of scenes.values() ) {
        if ( scene.chapter !== chapter ) {
            chapter = scene.chapter;
            gallery += `\n### ${ label( chapter ) }\n`;
        }
        const broken = scene.shots.some( shot => ! shot.ok );
        gallery += `\n<details${ broken ? ' open' : '' }><summary><b>${ label( scene.title ) }</b> — ${ label( scene.note ) }</summary>\n`;
        for ( const shot of scene.shots ) {
            const mobile = shot.screen === 'mobile';
            const url = base + shot.img;
            gallery += `\n**${ mobile ? 'Móvil' : 'Ordenador' }**\n\n`;
            if ( ! shot.ok ) {
                gallery += `> ✗ **${ label( shot.error ) }**\n\n`;
            }
            gallery += `<a href="${ url }"><img src="${ url }" width="${ mobile ? 240 : 760 }" alt="${ label( shot.title ) }"></a>\n`;
        }
        gallery += '\n</details>\n';
    }
    return gallery;
}

/** Preserve every byte outside the unique pair, including the Playground preview. */
function replaceGallery( body, text ) {
    const start = body.indexOf( START );
    const end = body.indexOf( END );
    const block = text ? `${ START }\n${ text }\n${ END }` : '';
    if ( start < 0 && end < 0 ) {
        return text ? `${ body }\n\n${ block }` : body;
    }
    assert( start >= 0 && end > start && body.lastIndexOf( START ) === start && body.lastIndexOf( END ) === end, 'Marcadores de galería ambiguos.' );
    return body.slice( 0, start ) + block + body.slice( end + END.length );
}

/** Use the PR from GitHub, never a branch lookup or a number from the artifact. */
async function target( { github, context } ) {
    const run = context.payload.workflow_run;
    const repo = `${ context.repo.owner }/${ context.repo.repo }`;
    if ( run && ( run.pull_requests?.length !== 1 || run.head_repository?.full_name !== repo ) ) {
        return null;
    }
    const number = run ? run.pull_requests[ 0 ].number : context.payload.pull_request.number;
    assert( Number.isSafeInteger( number ) && number > 0 );
    const { data: pr } = await github.rest.pulls.get( { ...context.repo, pull_number: number } );
    if ( pr.number !== number || pr.head.repo?.full_name !== repo ) {
        return null;
    }
    if ( pr.state === 'closed' ) {
        return { pr, action: 'remove' };
    }
    const current = run && pr.state === 'open' && pr.head.sha === run.head_sha
        && pr.head.ref === run.head_branch && pr.base.ref === context.payload.repository.default_branch;
    return { pr, action: current ? 'publish' : null };
}

/** A failure before capture may have no report at all. */
async function prepare( api ) {
    const current = await target( api );
    if ( ! current?.action ) {
        return;
    }
    const { core, github, context } = api;
    const run = context.payload.workflow_run;
    if ( current.action === 'publish' && run.conclusion === 'failure' ) {
        const { data } = await github.rest.actions.listWorkflowRunArtifacts( {
            ...context.repo, run_id: run.id, name: 'capturas',
        } );
        if ( ! data.artifacts.some( artifact => ! artifact.expired ) ) {
            return;
        }
    }
    core.setOutput( 'action', current.action );
}

/** Re-read the PR before each write. Undo a publication overtaken by a push or close. */
async function update( api, write = ( ...args ) => execFileSync( 'scripts/galeria-capturas.sh', args, { stdio: 'inherit' } ) ) {
    const current = await target( api );
    if ( ! current?.action ) {
        return;
    }
    const { github, context } = api;
    const { pr, action } = current;
    const number = String( pr.number );
    const publish = action === 'publish';
    if ( publish && api.action === 'remove' ) {
        return;
    }
    let gallery = '';
    if ( publish ) {
        const dir = join( process.env.RUNNER_TEMP, 'dot-validated' );
        gallery = render( JSON.parse( readFileSync( join( dir, 'index.json' ), 'utf8' ) ), pr, context );
        assert( replaceGallery( pr.body || '', gallery ).length <= 65536, 'La galería no cabe en el PR.' );
        write( 'publish', number, pr.head.sha, dir );
    } else {
        write( 'remove', number );
    }
    const latest = await target( api );
    if ( publish && latest?.action !== 'publish' ) {
        write( 'remove', number );
        gallery = '';
    }
    if ( ! latest ) {
        return;
    }
    const previous = latest.pr.body || '';
    const body = replaceGallery( previous, gallery );
    assert( body.length <= 65536, 'La galería no cabe en el PR.' );
    if ( body !== previous ) {
        await github.rest.pulls.update( { ...context.repo, pull_number: pr.number, body } );
    }
}

module.exports = { prepare, update, replaceGallery };
