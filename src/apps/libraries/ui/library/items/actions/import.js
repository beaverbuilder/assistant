import { useState } from 'react'
import { __ } from '@wordpress/i18n'
import { getWpRest } from 'assistant/utils/wordpress'
import { Libraries } from '@beaverbuilder/cloud-ui'
import { Button, Icon } from 'assistant/ui'
import { Selection } from '@beaverbuilder/fluid'
import { usePostMediaImport } from 'ui/library/use-post-media-import'
import { AlreadyExistsNote } from 'ui/library/already-exists-note'
import cloud from 'assistant/cloud'

export default () => {
  const { items, setItems, createNotice } = Libraries.LibraryContext.use()
  const { items: selectedItems, clearSelection, totalSelectedItems } = Selection.use()
	const [ currentItem, setCurrentItem ] = useState( null )
  const [ completedItemCount, setCompletedItemCount ] = useState( 0 )
	const importPostMedia = usePostMediaImport()
  const api = getWpRest().libraries()

  const getConfirmedSettingsIds = () => {
    const confirmedSettingsIds = []

    selectedItems.forEach( id => {
      const item = items.find( obj => obj.id === id )

      if ( item && 'settings' === item.type ) {
        const isConfirmed = confirm( __( 'Importing these settings will overwrite your existing settings, do you wish to continue?' ) + '\n' + item.name )

        if ( isConfirmed ) {
          confirmedSettingsIds.push( item.id )
        }
      }
    } )

    return confirmedSettingsIds
  }

  const importItems = async() => {
    let completedItemCount = 0
    let importedItemCount = 0
    let invalidItemCount = 0
    let invalidPosts = []
    let existingPosts = []
    const confirmedSettingsIds = getConfirmedSettingsIds()

    for ( const id of selectedItems ) {
      const item = items.find( obj => obj.id === id )

      if ( item !== undefined ) {
        setCurrentItem( item )
        
        if ( 'color' === item.type || 'code' === item.type ) {
          // invalidPosts.push( { name: item.name, type: item.type } )
          // invalidItemCount++
        } else if ( 'post' === item.type ) {
          await cloud.libraries.getItem( item.id ).then( async itemResponse => {
            await api.importPost( itemResponse.data ).then( async postResponse => {
              if ( postResponse.data.error && postResponse.data.error_code === 'post_type_not_registered' ) {
                invalidPosts.push( { name: item.name, type: postResponse.data.post_type } )
                invalidItemCount++
                return
              }

              if ( postResponse.data.already_exists ) {
                existingPosts.push( item )
                return
              }

              // Any other error created nothing, so there is no post to import media into or count.
              if ( postResponse.data.error ) {
                return
              }

              await importPostMedia( postResponse.data, itemResponse.data )
              importedItemCount++
            } )
          } )
        } else if ( 'settings' === item.type ) {
          if ( confirmedSettingsIds.includes( item.id ) ) {
            await api.importSettings( item.id )
            importedItemCount++
          }
        } else {
          await api.importItem( item )
          importedItemCount++
        }
      }

      completedItemCount++
      setCompletedItemCount( completedItemCount )
    }

    const invalidPostList = invalidPosts.map( post => (
      <li key={ post.name }>{ post.name } ({ post.type })</li>
    ) )

    if ( importedItemCount > 0 ) {
      createNotice( {
        status: 'success',
        shouldDismiss: false,
        content: (
          <>
            { __( 'Library items imported!' ) }
            { ( invalidItemCount > 0 ) && 
              <>
                { ' ' }
                { __( 'Some items were not able to be imported due to these post types not being registered on this site: ' ) }
                <br /><ul>{ invalidPostList }</ul>
              </>
            }
            <AlreadyExistsNote items={ existingPosts } />
          </>
        )
      } )
    } else if ( invalidItemCount > 0 ) {
      createNotice( {
        status: 'error',
        shouldDismiss: false,
        content: (
          <>
            { __( 'The selected items were not able to be imported due to these post types not being registered on this site: ' ) }
            <br /><ul>{ invalidPostList }</ul>
            <AlreadyExistsNote items={ existingPosts } />
          </>
        )
      } )
    } else {
      createNotice( {
        status: 'info',
        shouldDismiss: false,
        content: (
          <>
            { __( 'Nothing was imported.' ) }
            <AlreadyExistsNote items={ existingPosts } />
          </>
        )
      } )
    }

    setCompletedItemCount( 0 )
    clearSelection()
  }
  
  return (
    <>
      <Button
        disabled={ currentItem !== null }
        onClick={ importItems }
      >
        { __( 'Import' ) }
      </Button>
      { currentItem !== null &&
        <div className="fl-asst-import-bar">
          <p>
            { __( 'Import in progress. Navigating away from this view will stop the import process!' ) }
          </p>
          <LoadingBar
            progress={ ( completedItemCount / selectedItems.length ) * 100 }
          />
          <p style={ {
            fontStyle: 'italic',
            fontSize: '12px',
            marginTop: 'var(--fluid-sm-space)',
            whiteSpace: 'nowrap',
            overflow: 'hidden',
            textOverflow: 'ellipsis'
          } }>
            { __( 'Importing' ) } { currentItem.name }
          </p>
        </div>
      }
    </>
  )
}

const LoadingBar = ( { progress } ) => {
	return (
		<div
			style={ {
				background: 'var(--fluid-transparent-10)',
				borderRadius: 'var(--fluid-radius)',
				height: '6px'
			} }
		>
			<div
				style={ {
					background: 'var(--fluid-transparent-4)',
					borderRadius: 'var(--fluid-radius)',
					height: '6px',
					width: `${ progress }%`
				} }
			/>
		</div>
	)
}
