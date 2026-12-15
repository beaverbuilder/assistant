import React from 'react'
import { __ } from '@wordpress/i18n'
import { LibraryNav, formatItem, formatSection } from '@beaverbuilder/cloud-ui'
import { Page, Button, Icon } from 'assistant/ui'
import { useAppState, useSystemState } from 'assistant/data'
import Actions from './actions'
import { useFolderHandlers } from './use-folder-handlers'

const CreateFolderButton = ( { onCreate } ) => (
	<Button
		appearance="transparent"
		size="sm"
		title={ __( 'Create folder' ) }
		style={ { marginRight: 'var(--fluid-sm-space)' } }
		onClick={ e => {
			e.preventDefault()
			e.stopPropagation()
			onCreate()
		} }
	>
		<Icon.FolderPlus />
	</Button>
)

const getFolderProps = ( folderHandlers, canEdit, teamId = null ) => ( {
	canManageFolders: canEdit,
	canMoveLibrariesToFolder: canEdit,
	headerAccessory: canEdit ? (
		<CreateFolderButton onCreate={ () => folderHandlers.createFolder( teamId ) } />
	) : null,
	onRenameFolder: folderHandlers.renameFolder,
	onDeleteFolder: folderHandlers.deleteFolder,
	onMoveLibraryToFolder: folderHandlers.moveLibraryToFolder,
} )

const getItems = ( libraries, type = 'user', id = null ) => {
	const items = id ? libraries[ type ][ id ] : libraries[ type ]
	if ( ! items ) {
		return []
	}
	return items.map( formatItem )
}

const getFolders = ( folders, type = 'user', id = null ) => {
	const source = id ? folders?.[ type ]?.[ id ] : folders?.[ type ]
	return source || []
}

const getTeamSections = ( teams = [], libraries, folders, folderHandlers ) => {
	return teams.map( section => ( {
		...formatSection( section ),
		items: getItems( libraries, 'team', section.id ),
		folders: getFolders( folders, 'team', section.id ),
		canCreateLibraries: section.permissions.edit_libraries,
		...getFolderProps( folderHandlers, section.permissions.edit_libraries, section.id ),
	} ) )
}

const getSections = ( user, teams, libraries, folders, folderHandlers ) => {
	const communityLibs = getItems( libraries, 'access' )

	return [
		{
			key: 'user',
			label: user ? user.name : '',
			avatar: user?.avatar ? user.avatar.sizes.thumb.url : user?.gravatar?.md,
			to: '/libraries/user',
			items: getItems( libraries ),
			folders: getFolders( folders ),
			canCreateLibraries: true,
			...getFolderProps( folderHandlers, true ),
		},
		{
			key: 'shared',
			label: __( 'Shared Libraries' ),
			avatar: <Icon.Shared />,
			to: '/libraries/shared',
			isEnabled: !! libraries?.shared?.length,
			items: getItems( libraries, 'shared' ),
			canCreateLibraries: false,
		},
		{
			key: 'community',
			label: __( 'Community Libraries' ),
			avatar: <Icon.Swirl />,
			isEnabled: !! communityLibs.length,
			items: communityLibs,
			canCreateLibraries: false,
		},
		...getTeamSections( teams, libraries, folders, folderHandlers )
	]
}

// The Beaver Builder cloud panel passes its own data and setters; the Libraries app reads the store.
export default ( {
	preloadedLib = false,
	preloadedTeams = false,
	preloadedFolders = false,
	setPreloadedLib,
	setPreloadedFolders,
	isLoadingLibraries: preloadedLoading = false,
} ) => {
	const { cloudUser } = useSystemState()
	const store = useAppState( 'libraries' )
	const isPreloaded = !! preloadedLib
	const libraries = isPreloaded ? preloadedLib : store.libraries
	const teams = isPreloaded ? preloadedTeams : store.teams
	const folders = isPreloaded ? preloadedFolders : store.folders
	const isLoadingLibraries = isPreloaded ? preloadedLoading : store.isLoadingLibraries

	const folderHandlers = useFolderHandlers( {
		libraries,
		setLibraries: setPreloadedLib,
		setFolders: setPreloadedFolders,
		isPreloaded,
	} )

	return (
		<Page
			title={ __( 'Libraries' ) }
			icon={ <Icon.Library context="sidebar" /> }
			shouldShowBackButton={ false }
			actions={ <Actions /> }
			padX={ false }
			padY={ false }
		>
			<LibraryNav
				sections={ getSections( cloudUser, teams, libraries, folders, folderHandlers ) }
				isLoading={ isLoadingLibraries }
				linkSectionHeaders={ false }
				displayItemsAs="grid"
			/>
		</Page>
	)
}
