import { __ } from '@wordpress/i18n'
import { getSystemActions, getAppActions } from 'assistant/data'
import cloud from 'assistant/cloud'
import {
	addFolder,
	removeFolder,
	replaceItem,
	clearFolderFromLibraries,
	findLibrary,
} from './folder-state'

const notifyError = ( error, fallback ) => {
	getSystemActions().createNotice( {
		status: 'error',
		content: error?.response?.data?.message || fallback,
	} )
}

const askFolderName = ( label, current = '' ) => {
	const name = ( prompt( label, current ) || '' ).trim()
	return name && name !== current ? name : null
}

// The Beaver Builder cloud panel holds libraries and folders in its own state.
const getLocalWriters = ( setLibraries, setFolders ) => ( {
	addFolder: folder => setFolders( prev => addFolder( prev, folder ) ),
	updateFolder: folder => setFolders( prev => replaceItem( prev, folder ) ),
	updateLibrary: library => setLibraries( prev => replaceItem( prev, library ) ),
	removeFolder: folder => {
		setFolders( prev => removeFolder( prev, folder ) )
		setLibraries( prev => clearFolderFromLibraries( prev, folder ) )
	},
} )

const getStoreWriters = libraries => {
	const actions = getAppActions( 'libraries' )
	return {
		addFolder: actions.addFolder,
		updateFolder: actions.updateFolder,
		updateLibrary: actions.updateLibrary,
		removeFolder: folder => {
			const cleared = clearFolderFromLibraries( libraries, folder )
			actions.removeFolder( folder.id )
			if ( 'team' === folder.owner_type ) {
				actions.setTeamLibraries( folder.owner_id, cleared.team[ folder.owner_id ] )
			} else {
				actions.setUserLibraries( cleared.user )
			}
		},
	}
}

const createFolder = async( writers, teamId = null ) => {
	const name = askFolderName( __( 'New folder name' ) )
	if ( ! name ) {
		return
	}

	let response
	try {
		response = await cloud.libraries.createFolder( { name, team_id: teamId || undefined } )
	} catch ( error ) {
		return notifyError( error, __( 'Unable to create folder.' ) )
	}
	writers.addFolder( response.data )
}

const renameFolder = async( writers, folder ) => {
	const name = askFolderName( __( 'Rename folder' ), folder.name )
	if ( ! name ) {
		return
	}

	let response
	try {
		response = await cloud.libraries.renameFolder( folder.id, { name } )
	} catch ( error ) {
		return notifyError( error, __( 'Unable to rename folder.' ) )
	}
	writers.updateFolder( response.data )
}

const deleteFolder = async( writers, folder ) => {
	if ( ! confirm( __( 'Do you really want to delete this folder?' ) ) ) {
		return
	}

	try {
		await cloud.libraries.deleteFolder( folder.id )
	} catch ( error ) {
		return notifyError( error, __( 'Unable to delete folder.' ) )
	}
	writers.removeFolder( folder )
}

const getMovePayload = ( library, folderId ) => ( {
	name: library.name,
	description: library.description || '',
	visibility: library.visibility || ( library.is_public ? 'public' : 'private' ),
	for_sale: !! library.for_sale,
	price: library.price || 0,
	library_folder_id: folderId,
} )

const moveLibraryToFolder = async( writers, libraries, libraryId, folderId, section ) => {
	const library = findLibrary( libraries, libraryId, section )
	if ( ! library ) {
		const error = new Error( 'Library not found.' )
		notifyError( error, __( 'Library not found.' ) )
		throw error
	}
	if ( ( library.library_folder_id || null ) === ( folderId || null ) ) {
		return
	}

	let response
	try {
		response = await cloud.libraries.update( library.id, getMovePayload( library, folderId ) )
	} catch ( error ) {
		notifyError( error, __( 'Unable to move library to folder.' ) )
		throw error
	}

	// The update response can pick a different fallback thumbnail than the list does, and a move must not change the card image.
	writers.updateLibrary( { ...response.data, media: library.media } )
	return response
}

export const useFolderHandlers = ( { libraries, setLibraries, setFolders, isPreloaded } ) => {
	const writers = isPreloaded ?
		getLocalWriters( setLibraries, setFolders ) :
		getStoreWriters( libraries )

	return {
		createFolder: teamId => createFolder( writers, teamId ),
		renameFolder: folder => renameFolder( writers, folder ),
		deleteFolder: folder => deleteFolder( writers, folder ),
		moveLibraryToFolder: ( libraryId, folderId, section ) => {
			return moveLibraryToFolder( writers, libraries, libraryId, folderId, section )
		},
	}
}
