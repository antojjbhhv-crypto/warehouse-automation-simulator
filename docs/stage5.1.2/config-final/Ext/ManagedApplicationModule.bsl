Процедура ПриНачалеРаботыСистемы()
	
	Если ПараметрЗапуска = "WAS_TESTS" Тогда
		ОткрытьФорму("DataProcessor.WAS_TestRunner.Form.Форма");
	ИначеЕсли ПараметрЗапуска = "WAS_SMOKE" Тогда
		ОткрытьФорму("DataProcessor.WAS_SmokeTest.Form.Форма");
	КонецЕсли;
	
КонецПроцедуры