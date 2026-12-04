/*
 * This file is part of the TYPO3 CMS project.
 *
 * It is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License, either version 2
 * of the License, or any later version.
 *
 * For the full copyright and license information, please read the
 * LICENSE.txt file that was distributed with this source code.
 *
 * The TYPO3 project - inspiring people to share!
 */

function validateForm(theFormname, theFieldlist, goodMess, badMess, emailMess) {
	let formObject = document[theFormname];
	if (!formObject) {
		formObject = document.getElementById(theFormname);
	}
	if (!formObject) {
		return true;
	}

	let msg = '';
	if (theFieldlist) {
		const parts = String(theFieldlist).split(',');
		let index = 0;

		while (index < parts.length && parts[index] !== '') {
			let theField = parts[index];
			let theEreg = '';
			let theEregMsg = '';
			let specialMode = '';

			// Check special modes:
			if (theField === '_EREG') {
				// EREG mode: _EREG,[error msg],[JS ereg],[fieldname],[field Label]
				specialMode = theField;
				index++;
				theEregMsg = parts[index] ?? '';
				index++;
				theEreg = parts[index] ?? '';
			} else if (theField === '_EMAIL') {
				specialMode = theField;
			}

			// Get real field name if special mode has been set:
			if (specialMode) {
				index++;
				theField = parts[index] ?? '';
			}

			index++;
			const theLabel = parts[index] ?? '';

			if (theField && formObject[theField]) {
				const fObj = formObject[theField];
				const type = fObj.type || 'radio';
				let value = '';

				switch (type) {
					case 'text':
					case 'textarea':
					case 'password':
					case 'file':
						value = fObj.value;
						break;
					case 'select-one':
						if (fObj.selectedIndex >= 0) {
							value = fObj.options[fObj.selectedIndex].value;
						}
						break;
					case 'select-multiple':
						for (let a = 0; a < fObj.length; a++) {
							if (fObj.options[a].selected) {
								value += fObj.options[a].value;
							}
						}
						break;
					case 'radio':
					case 'checkbox':
						if (fObj.length) {
							for (let a = 0; a < fObj.length; a++) {
								if (fObj[a].checked) {
									value = fObj[a].value;
								}
							}
						} else if (fObj.checked) {
							value = fObj.value;
						}
						break;
					default:
						value = '1';
				}

				switch (specialMode) {
					case '_EMAIL': {
						const theRegExNotValid = /(@.*@)|(\.\.)|(@\.)|(\.@)|(^\.)/i;
						const theRegExIsValid = /^[^\s@]+@[a-zA-Z0-9.-]+\.([a-zA-Z]{2,24}|[0-9]{1,3})$/;
						if (!theRegExIsValid.test(value) || theRegExNotValid.test(value)) {
							msg += '\n' + theLabel + ' (' + (emailMess || 'Email address not valid!') + ')';
						}
						break;
					}
					case '_EREG': {
						const theRegExIsValid = new RegExp(theEreg);
						if (!theRegExIsValid.test(value)) {
							msg += '\n' + theLabel + ' (' + theEregMsg + ')';
						}
						break;
					}
					default:
						if (!value) {
							msg += '\n' + theLabel;
						}
						break;
				}
			}
			index++;
		}
	}

	if (msg) {
		const theBadMess = (badMess || 'You must fill in these fields:') + '\n';
		alert(theBadMess + msg);
		return false;
	}

	if (goodMess) {
		alert(goodMess);
	}
	return true;
}
