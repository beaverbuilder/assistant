// Pure updates for the { user: [], team: { [teamId]: [] } } shape that both folders and libraries use.

const isTeam = item => 'team' === item.owner_type

const getTeamList = ( state, teamId ) => state.team?.[ teamId ] || []

const setTeamList = ( state, teamId, list ) => ( {
	...state,
	team: { ...state.team, [ teamId ]: list },
} )

const setOwnerList = ( state, owner, update ) => {
	if ( isTeam( owner ) ) {
		return setTeamList( state, owner.owner_id, update( getTeamList( state, owner.owner_id ) ) )
	}
	return { ...state, user: update( state.user || [] ) }
}

export const addFolder = ( folders, folder ) => {
	return setOwnerList( folders, folder, list => [ ...list, folder ] )
}

export const removeFolder = ( folders, folder ) => {
	return setOwnerList( folders, folder, list => list.filter( f => f.id !== folder.id ) )
}

// Works for a renamed folder and for a moved library.
export const replaceItem = ( state, item ) => {
	return setOwnerList( state, item, list => list.map( i => i.id === item.id ? item : i ) )
}

export const clearFolderFromLibraries = ( libraries, folder ) => {
	return setOwnerList( libraries, folder, list => list.map( library => {
		if ( library.library_folder_id !== folder.id ) {
			return library
		}
		return { ...library, library_folder_id: null, folder_name: null }
	} ) )
}

export const findLibrary = ( libraries, libraryId, section ) => {
	if ( 'user' === section.key ) {
		return libraries.user?.find( l => l.id === libraryId )
	}
	if ( section.key?.startsWith( 'team-' ) && section.id ) {
		return libraries.team?.[ section.id ]?.find( l => l.id === libraryId )
	}
}
