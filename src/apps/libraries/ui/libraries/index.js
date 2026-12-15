import React, { useEffect, useState } from 'react'
import { __ } from '@wordpress/i18n'
import { LibraryNav, formatItem, formatSection } from '@beaverbuilder/cloud-ui'
import { Page, Button, Icon } from 'assistant/ui'
import { useAppState, useSystemState } from 'assistant/data'
import Actions from './actions'
import { useFolderHandlers } from './use-folder-handlers'

const getSections = ( user, teams, libraries, folders, folderHandlers ) => {

	const getItems = ( type = 'user', id = null ) => {
		const items = id ? libraries[ type ][ id ] : libraries[ type ]
		if ( ! items ) {
			return []
		}
		return items.map( formatItem )
	}

	const getFolders = ( type = 'user', id = null ) => {
		const source = id ? folders?.[ type ]?.[ id ] : folders?.[ type ]
		return source || []
	}

	const getTeamSections = ( teams = [] ) => {
		return teams.map( section => ( {
			...formatSection( section ),
			items: getItems( 'team', section.id ),
			folders: getFolders( 'team', section.id ),
			canCreateLibraries: section.permissions.edit_libraries,
			canManageFolders: section.permissions.edit_libraries,
			headerAccessory: section.permissions.edit_libraries ? (
				<Button
					appearance="transparent"
					size="sm"
					title={ __( 'Create folder' ) }
					style={ { marginRight: 'var(--fluid-sm-space)' } }
					onClick={ e => {
						e.preventDefault()
						e.stopPropagation()
						folderHandlers.createFolder( section.id )
					} }
				>
					<Icon.FolderPlus />
				</Button>
			) : null,
			onRenameFolder: folder => folderHandlers.renameFolder( folder ),
			onDeleteFolder: folder => folderHandlers.deleteFolder( folder ),
			canMoveLibrariesToFolder: section.permissions.edit_libraries,
			onMoveLibraryToFolder: folderHandlers.moveLibraryToFolder,
		} ) )
	}

	const communityLibs = getItems( 'access' )

	const sections = [
		{
			key: 'user',
			label: user ? user.name : '',
			avatar: user?.avatar ? user.avatar.sizes.thumb.url : user?.gravatar?.md,
			to: '/libraries/user',
			items: getItems(),
			folders: getFolders( 'user' ),
			canCreateLibraries: true,
			canManageFolders: true,
			headerAccessory: (
				<Button
					appearance="transparent"
					size="sm"
					title={ __( 'Create folder' ) }
					style={ { marginRight: 'var(--fluid-sm-space)' } }
					onClick={ e => {
						e.preventDefault()
						e.stopPropagation()
						folderHandlers.createFolder()
					} }
				>
					<Icon.FolderPlus />
				</Button>
			),
			onRenameFolder: folder => folderHandlers.renameFolder( folder ),
			onDeleteFolder: folder => folderHandlers.deleteFolder( folder ),
			canMoveLibrariesToFolder: true,
			onMoveLibraryToFolder: folderHandlers.moveLibraryToFolder,
		},
		{
			key: 'shared',
			label: __( 'Shared Libraries' ),
			avatar: <Icon.Shared />,
			to: '/libraries/shared',
			isEnabled: !! libraries?.shared?.length,
			items: getItems( 'shared' ),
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
		...getTeamSections( teams )
	]

	return sections
}

export default ( {
	preloadedLib = false,
	preloadedTeams = false,
	preloadedFolders = false,
	isLoadingLibraries: preloadedLoading = false,
} ) => {
	const { cloudUser } = useSystemState()
	const {
		libraries: storeLibraries,
		teams: storeTeams,
		folders: storeFolders,
		isLoadingLibraries: storeLoading,
	} = useAppState( 'libraries' )

	const isPreloaded = !! preloadedLib
	const [ libraries, setLibraries ] = useState( preloadedLib || null )
	const [ teams, setTeams ] = useState( preloadedTeams || null )
	const [ folders, setFolders ] = useState( preloadedFolders || { user: [], team: {} } )

	useEffect( () => {
		if ( preloadedLib ) {
			setLibraries( preloadedLib )
		}
	}, [ preloadedLib ] )

	useEffect( () => {
		if ( preloadedTeams ) {
			setTeams( preloadedTeams )
		}
	}, [ preloadedTeams ] )

	useEffect( () => {
		if ( preloadedFolders ) {
			setFolders( preloadedFolders )
		}
	}, [ preloadedFolders ] )

	const librariesData = isPreloaded ? libraries : storeLibraries
	const teamsData = isPreloaded ? teams : storeTeams
	const foldersData = isPreloaded ? folders : storeFolders
	const isLoadingLibraries = isPreloaded ? preloadedLoading : storeLoading

	const folderHandlers = useFolderHandlers( {
		libraries: librariesData,
		setLibraries,
		setFolders,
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
				sections={ getSections( cloudUser, teamsData, librariesData, foldersData, folderHandlers ) }
				isLoading={ isLoadingLibraries }
				linkSectionHeaders={ false }
				displayItemsAs="grid"
			/>
		</Page>
	)
}
