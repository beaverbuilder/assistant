import React from 'react'
import { __ } from '@wordpress/i18n'

// Lists the library items a bulk import skipped because the site already has them.
export const AlreadyExistsNote = ( { items } ) => {
	if ( ! items.length ) {
		return null
	}

	return (
		<>
			{ ' ' }
			{ __( 'These items are already on this site and were skipped: ' ) }
			<br /><ul>{ items.map( item => <li key={ item.id }>{ item.name }</li> ) }</ul>
		</>
	)
}
