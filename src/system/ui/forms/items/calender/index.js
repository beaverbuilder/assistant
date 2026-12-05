import React from 'react'
import { Button } from 'ui'
import { DateTimePicker, Dropdown } from '@wordpress/components'
import { getSettings, getDate, dateI18n } from '@wordpress/date'
import './style.scss'

// The value is a site-local datetime with no offset, as DateTimePicker reads and returns it.
export const CalenderItem = ( {
	value,
	onChange = () => {},
} ) => {
	const settings = getSettings()
	const is12HourTime = /a(?!\\)/i.test(
		settings.formats.time
			.toLowerCase() // Test only the lower case a
			.replace( /\\\\/g, '' ) // Replace "//" with empty strings
			.split( '' )
			.reverse()
			.join( '' ) // Reverse the string and test for "a" not followed by a slash
	)

	// getDate() reads the value in the site's timezone, not the browser's.
	const label = dateI18n( settings.formats.datetime, getDate( value ) )

	// The second argument keeps the date where FL.Assistant.ui callers got it before.
	const handleChange = date => onChange( date, date )

	// A WP Dropdown renders outside the .fluid root, beyond FLUID's global button and input styles.
	return (
		<Dropdown
			className="fl-asst-calendar"
			contentClassName="fl-asst-calendar-popover"
			popoverProps={ { placement: 'bottom-end' } }
			renderToggle={ ( { isOpen, onToggle } ) => (
				<Button onClick={ onToggle } aria-expanded={ isOpen }>{label}</Button>
			) }
			renderContent={ () => (
				<DateTimePicker
					currentDate={ value }
					onChange={ handleChange }
					is12Hour={ is12HourTime }
				/>
			) }
		/>
	)
}
