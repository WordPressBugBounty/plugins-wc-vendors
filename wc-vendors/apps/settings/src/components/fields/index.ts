// Register the field components in the FieldRenderer type map.
import { registerFieldType } from './field-types'
import ActionButton from './ActionButton.vue'
import ColorField from './ColorField.vue'
import EmailField from './EmailField.vue'
import ImageField from './ImageField.vue'
import RadioField from './RadioField.vue'
import CheckboxField from './CheckboxField.vue'
import FieldMatrix from './FieldMatrix.vue'
import EmailDirectory from './EmailDirectory.vue'
import MultiSelectField from './MultiSelectField.vue'
import NumberField from './NumberField.vue'
import PageSelectField from './PageSelectField.vue'
import RepeaterField from './RepeaterField.vue'
import SelectField from './SelectField.vue'
import TextareaField from './TextareaField.vue'
import TextField from './TextField.vue'
import WebhookHealthCard from './WebhookHealthCard.vue'
import WysiwygField from './WysiwygField.vue'

registerFieldType('text', TextField)
registerFieldType('number', NumberField)
registerFieldType('email', EmailField)
registerFieldType('color', ColorField)
registerFieldType('radio', RadioField)
registerFieldType('image', ImageField)
registerFieldType('checkbox', CheckboxField)
registerFieldType('select', SelectField)
registerFieldType('multiselect', MultiSelectField)
registerFieldType('page', PageSelectField)
registerFieldType('textarea', TextareaField)
registerFieldType('wysiwyg', WysiwygField)
registerFieldType('matrix', FieldMatrix)
registerFieldType('repeater', RepeaterField)
registerFieldType('action', ActionButton)
registerFieldType('webhook_health', WebhookHealthCard)
registerFieldType('email_directory', EmailDirectory)
