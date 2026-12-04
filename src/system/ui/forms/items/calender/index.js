import React from 'react'
import { Button } from 'ui'
import { DateTimePicker, Dropdown } from '@wordpress/components'
import { getSettings, getDate, dateI18n } from '@wordpress/date'
import './style.scss'

// The value is a site-local datetime with no offset (2025-09-25T17:30:00), the same shape DateTimePicker reads and returns.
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

	// getDate() reads the value in the site's timezone, so the label doesn't shift by the browser's offset.
	const label = dateI18n( settings.formats.datetime, getDate( value ) )

	// A WP Dropdown renders the picker outside the .fluid root, so FLUID's global button and input styles don't reach it.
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
					onChange={ onChange }
					is12Hour={ is12HourTime }
				/>
			) }
		/>
	)
}
