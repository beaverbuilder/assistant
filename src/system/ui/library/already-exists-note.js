import React from 'react'
import { __ } from '@wordpress/i18n'

// Lists the library items a bulk import skipped because the site already has them.
export const AlreadyExistsNote = ( { names } ) => {
	if ( ! names.length ) {
		return null
	}

	return (
		<>
			{ ' ' }
			{ __( 'These items are already on this site and were skipped: ' ) }
			<br /><ul>{ names.map( name => <li key={ name }>{ name }</li> ) }</ul>
		</>
	)
}
